<?php

namespace Mad\Http\Controllers;

use Illuminate\Http\Request;
use Mad\Service\MadUploadStorage;
use Symfony\Component\HttpFoundation\Response;

/**
 * MadDownloadController — serve arquivos de upload (rota mad.download).
 *
 * Substitui o download.php do framework legado. Os campos de arquivo (file-field,
 * image-field, avatar-field, multi-file-field, signature-field) persistem
 * paths RELATIVOS à raiz do projeto (ex: "uploads/abc123_foto.jpg" — ver
 * MadForm::_normalizeUploadFolder) e geram URLs via mad_download_url().
 *
 * Segurança:
 *  - rota protegida por web + mad.auth (só usuário logado) + signed:relative
 *    (URL infalsificável, ~6h — o usuário só possui URLs que uma página que
 *    ele pode ver renderizou);
 *  - a URL é da pessoa que a recebeu (`u` assinado, fw#713): outra pessoa
 *    logada, mesmo da mesma empresa, recebe 403 ({@see assertRecipient()});
 *  - path precisa ser relativo, sem null byte, sem "..", sem backslash;
 *  - prefixos protegidos config('mad.download_protected_dirs',
 *    ['files', 'app-uuid']) NUNCA são servidos — GED tem ACL própria e
 *    endpoint dedicado. Fora isso qualquer pasta do disco de uploads serve:
 *    o `folder=` dos campos é livre (MadUploadPath) e o IO é rooted no disco
 *    privado, então allowlist de primeiro segmento só quebrava preview de
 *    pasta custom (pessoas/avatares → 403) sem ganho real;
 *  - blocklist de extensões executáveis/sensíveis (espelha
 *    MadForm::_sanitizeUploadName — defesa em profundidade caso algo entre
 *    no diretório por fora do upload sanitizado);
 *  - conteúdo ATIVO (xml, svg, html…) só no MODO ANEXO (`att=1`, posto por
 *    `mad_download_url(..., attachment: true)` e coberto pela assinatura —
 *    fw#570): attachment + octet-stream + nosniff + CSP `sandbox`, o navegador
 *    salva e nunca renderiza no domínio do app. Fora dele, 403.
 *
 * Todo IO passa pela API de Filesystem do Laravel via MadUploadStorage
 * (default 'mad_uploads' em storage/app/mad, ou MAD_UPLOAD_DISK=s3 etc) —
 * sempre streamado pelo app (StreamedResponse), nunca URL direta de bucket.
 */
class MadDownloadController
{
    /** Extensões nunca servidas, em modo nenhum (executável / sensível). */
    private const FORBIDDEN_EXTENSIONS = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar',
        'cgi', 'pl', 'sh', 'htaccess', 'htpasswd', 'env', 'ini',
    ];

    /**
     * Conteúdo ATIVO (renderiza/executa same-origin → stored XSS): só no modo
     * anexo (`att=1` assinado, fw#570), que nunca deixa o navegador renderizar.
     */
    private const ACTIVE_EXTENSIONS = [
        'svg', 'svgz', 'html', 'htm', 'xhtml', 'xml', 'mathml', 'vtt',
    ];

    /**
     * Cache do navegador para o arquivo baixado (privado, nunca em proxy). A URL
     * assinada fica igual dentro da hora (mad_download_url); depois disto o
     * navegador revalida com If-None-Match / If-Modified-Since e recebe 304.
     */
    private const BROWSER_CACHE_SECONDS = 600;

    /** CSP do modo anexo: se o arquivo for aberto mesmo assim, nada roda nem carrega. */
    private const ATTACHMENT_CSP = "sandbox; default-src 'none'";

    /**
     * Únicas extensões servidas INLINE (preview de <img>/<embed>), com o MIME
     * explícito usado no serve a partir do disco de uploads (nunca confiar em
     * metadata remota). Qualquer outra é forçada a attachment — nunca
     * renderizar tipo ativo same-origin.
     */
    private const SAFE_INLINE_MIME = [
        'pdf'  => 'application/pdf',
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
    ];

    /**
     * MIME com que o arquivo abre NA TELA (prévia: `<iframe>` do PDF, `<img>`),
     * ou null quando o tipo nunca abre na tela e só baixa. É a mesma lista que
     * a rota usa — quem monta a URL de prévia ({@see mad_preview_url()}) não
     * oferece prévia a tipo que a rota mandaria baixar.
     */
    public static function inlineMime(string $path): ?string
    {
        return self::SAFE_INLINE_MIME[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
    }

    public function __invoke(Request $request): Response
    {
        $file = (string) $request->query('file', '');

        // Modo anexo (fw#570): vem da URL assinada, o navegador não o põe.
        $forcedAttachment = $request->boolean('att');

        $relative = $this->validatedRelativePath($file, $forcedAttachment);
        $own      = (string) $request->query('own', '');
        $this->assertRecipient((string) $request->query('u', ''), $own);
        $this->assertOwnerSees($relative, $own);

        // Nome de exibição: param basename (sanitizado) ou o nome real.
        // Calculado do path RELATIVO — idêntico ao basename do absoluto legado.
        $basename = (string) $request->query('basename', '');
        $basename = $basename !== '' ? basename(str_replace('\\', '/', $basename)) : basename($relative);

        // dl=1 (ou basename explícito) força attachment; extensões fora do
        // allowlist inline também são forçadas a attachment (nunca renderizar
        // tipo ativo same-origin). Só png/jpg/gif/webp/pdf servem inline.
        $extension  = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
        $safeInline = array_key_exists($extension, self::SAFE_INLINE_MIME);
        $asAttachment = $forcedAttachment
            || $request->boolean('dl')
            || $request->query('basename') !== null
            || !$safeInline;

        // nosniff sempre: impede o browser de "adivinhar" e renderizar como
        // outro tipo (defesa contra content-type sniffing / MIME confusion).
        // Content-Type SÓ da extensão (nunca metadata do storage).
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Type'           => $safeInline ? self::SAFE_INLINE_MIME[$extension] : 'application/octet-stream',
        ];
        if ($forcedAttachment) {
            $headers['Content-Security-Policy'] = self::ATTACHMENT_CSP;
        }
        $disposition = $asAttachment ? 'attachment' : 'inline';
        // Prévia na própria tela (`<iframe src="mad_download_url($pdf)">`): o
        // arquivo inline de tipo seguro aceita moldura SÓ do próprio app. O
        // `frame-ancestors` vale mesmo com o X-Frame-Options: DENY que o app
        // põe em toda resposta (o navegador dá precedência ao CSP); o
        // SAMEORIGIN cobre quem só lê o cabeçalho antigo.
        if (!$asAttachment) {
            $headers['Content-Security-Policy'] = "frame-ancestors 'self'";
            $headers['X-Frame-Options']         = 'SAMEORIGIN';
        }

        // Disco de uploads (default storage/app/mad ou MAD_UPLOAD_DISK=s3),
        // streamando pelo app — modelo signed-URL + mad.auth + bucket privado.
        if (!MadUploadStorage::exists($relative)) {
            abort(404);
        }

        // Validadores baratos (data + tamanho, sem ler o conteúdo): a mesma
        // mídia pedida de novo pela tela (lista que se atualiza sozinha) vira
        // 304 sem corpo, em vez de passar o arquivo inteiro pelo PHP de novo.
        [$modified, $size] = MadUploadStorage::stat($relative);
        $etag = $modified !== null
            ? substr(sha1($relative . '|' . $modified . '|' . $size . '|' . $disposition), 0, 20)
            : null;

        if ($etag !== null) {
            $probe = new Response();
            $this->applyBrowserCache($probe, $etag, $modified);
            if ($probe->isNotModified($request)) {
                $probe->headers->set('X-Content-Type-Options', 'nosniff');

                return $probe;
            }
        }

        $streamed = MadUploadStorage::response($relative, $basename, $headers, $disposition);
        $streamed->setPrivate();
        if ($etag !== null) {
            $this->applyBrowserCache($streamed, $etag, $modified);
        }

        return $streamed;
    }

    private function applyBrowserCache(Response $response, string $etag, int $modified): void
    {
        $response->setPrivate();
        $response->setMaxAge(self::BROWSER_CACHE_SECONDS);
        $response->setEtag($etag);
        $response->setLastModified((new \DateTimeImmutable())->setTimestamp($modified));
    }

    /**
     * Id de quem vai abrir a URL (`u`, fw#713): o informado, ou o usuário logado
     * da sessão que monta a página. null fora de uma sessão logada (fila,
     * agendador, comando, render sem o app).
     */
    public static function recipient(int|string|null $user = null): ?string
    {
        if ($user === null) {
            try {
                $user = function_exists('app') && app()->bound('session') && session('logged')
                    ? session('userid')
                    : null;
            } catch (\Throwable) {
                $user = null;
            }
        }
        $user = is_scalar($user) ? trim((string) $user) : '';

        return $user !== '' && $user !== '0' ? $user : null;
    }

    /**
     * A URL é de quem a recebeu (fw#713). A assinatura cobre `file`, `basename`
     * e o prazo, mas não dizia QUEM recebeu: um link de anexo colado num chat ou
     * e-mail abria para qualquer pessoa logada no app, de qualquer empresa, até
     * vencer (6 a 7 h). Agora:
     *  - com `u`: só a mesma pessoa logada abre; outra recebe 403;
     *  - sem `u` e com `own`: vale a conferência do dono ({@see assertOwnerSees()});
     *  - sem os dois (URL de antes desta versão, ou montada fora de uma sessão
     *    sem dizer para quem): 403.
     */
    private function assertRecipient(string $u, string $own): void
    {
        if ($u === '') {
            if ($own === '') {
                abort(403);
            }

            return;
        }
        $current = self::recipient();
        if ($current === null || !hash_equals($u, $current)) {
            abort(403);
        }
    }

    /**
     * URL assinada com o dono do arquivo (`own`, fw#537): quem baixa tem de
     * enxergar o registro — a consulta roda com os escopos de empresa e unidade
     * ativos — e o caminho tem de estar numa coluna dele (um caminho trocado no
     * banco para o arquivo de outro registro não serve mais pelo link antigo).
     * O parâmetro é coberto pela assinatura: o navegador não o troca.
     */
    private function assertOwnerSees(string $relative, string $own): void
    {
        if ($own === '') {
            return;
        }
        $decoded = json_decode((string) base64_decode(strtr($own, '-_', '+/'), true), true);
        if (!is_array($decoded) || count($decoded) !== 2 || !is_string($decoded[0]) || !is_scalar($decoded[1])) {
            abort(403);
        }
        [$class, $key] = $decoded;
        if (!class_exists($class) || !is_subclass_of($class, \Illuminate\Database\Eloquent\Model::class)) {
            abort(403);
        }
        try {
            $record = $class::query()->whereKey($key)->first();
        } catch (\Throwable) {
            $record = null;
        }
        if ($record === null) {
            abort(403);
        }
        foreach ($record->getAttributes() as $value) {
            if (is_resource($value)) { // coluna `bytea` do PostgreSQL
                $value = \Mad\Service\MadDbFile::text($value);
            }
            if (!is_string($value) || $value === '') {
                continue;
            }
            if ($value === $relative || in_array($relative, array_map('trim', explode(',', $value)), true)) {
                return;
            }
            $list = str_starts_with(ltrim($value), '[') ? json_decode($value, true) : null;
            if (is_array($list) && self::listHasPath($list, $relative)) {
                return;
            }
        }
        abort(403);
    }

    /** Lista JSON de arquivos (`["a.pdf"]` ou `[{"path": "a.pdf"}]`) traz o caminho? */
    private static function listHasPath(array $list, string $relative): bool
    {
        foreach ($list as $item) {
            if ($item === $relative || (is_array($item) && in_array($relative, $item, true))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Valida a forma do path relativo; aborta 400/403 se inválido. Conteúdo
     * ativo só passa no modo anexo ({@see ACTIVE_EXTENSIONS}).
     */
    private function validatedRelativePath(string $file, bool $forcedAttachment = false): string
    {
        if ($file === '' || str_contains($file, "\0")) {
            abort(400, 'Invalid file parameter.');
        }

        $file = str_replace('\\', '/', $file);

        // Absoluto (Unix ou drive Windows) ou traversal → fora.
        if ($file[0] === '/' || preg_match('#^[a-zA-Z]:/#', $file) || str_contains($file, '..')) {
            abort(403, 'Path not allowed.');
        }

        $file = ltrim($file, './');

        // Nenhum segmento oculto (.git, .env, .anything).
        foreach (explode('/', $file) as $segment) {
            if ($segment === '' || $segment[0] === '.') {
                abort(403, 'Path not allowed.');
            }
        }

        // Prefixos NUNCA servidos pela rota genérica, mesmo com assinatura
        // válida: GED tem ACL por-documento + endpoint dedicado (ged.download);
        // app-uuid é metadado de instalação. Deny absoluto.
        //
        // Isto SUBSTITUI a allowlist mad.download_dirs (['uploads']): o
        // `folder=` dos campos aceita qualquer pasta segura do disco de uploads
        // (MadUploadPath), então um avatar em pessoas/avatares/ salvava e o
        // preview voltava 403 calado. Todo IO já é rooted no disco privado
        // (MadUploadStorage), traversal/dot-segment morrem acima e a URL é
        // assinada — servir o resto do disco tem a mesma confiança do uploads/.
        $protected = (array) config('mad.download_protected_dirs', ['files', 'app-uuid']);
        foreach ($protected as $dir) {
            $dir = trim(str_replace('\\', '/', (string) $dir), '/');
            if ($dir !== '' && ($file === $dir || str_starts_with($file, $dir . '/'))) {
                abort(403, 'Directory not allowed.');
            }
        }

        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (in_array($extension, self::FORBIDDEN_EXTENSIONS, true)
            || (!$forcedAttachment && in_array($extension, self::ACTIVE_EXTENSIONS, true))) {
            abort(403, 'File type not allowed.');
        }

        return $file;
    }

}
