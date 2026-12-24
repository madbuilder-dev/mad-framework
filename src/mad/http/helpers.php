<?php

/**
 * Helpers HTTP do MAD — carregado via composer files (sempre disponível,
 * inclusive em render standalone do MadBlade sem o app Laravel bootado).
 */

if (!function_exists('mad_download_url')) {
    /**
     * URL para servir um arquivo de upload via rota mad.download.
     *
     * Com `$owner` (o registro de quem é o arquivo — fw#537), a assinatura leva
     * o model e a chave dele: a rota só serve o arquivo se quem baixa enxerga
     * esse registro (escopos de empresa e unidade ativos) e se o caminho ainda
     * está numa coluna dele. Sem `$owner`, como sempre (compatível).
     *
     * Com `$attachment` (fw#570), a URL assinada leva o MODO ANEXO: a rota
     * sempre manda baixar (nunca abre na tela), com nosniff e CSP `sandbox`, e
     * só nesse modo serve conteúdo ativo — XML de nota fiscal, SVG, HTML. Sem
     * ele esses tipos seguem recusados (403). Executáveis (php, sh…) e
     * arquivos sensíveis (.env, .ini…) nunca são servidos.
     *
     * A URL é de QUEM a recebeu (fw#713): a assinatura leva o usuário logado
     * que montou a página (`u`) e a rota recusa (403) qualquer outra pessoa —
     * um link colado num chat, e-mail ou chamado não abre para quem o recebe.
     * Fora de uma sessão (fila, agendador, comando), passe `$user` com o id de
     * quem vai abrir o link; sem usuário e sem `$owner` a rota recusa a URL.
     *
     * @param string          $path       Path relativo persistido pelo MadForm (ex: "uploads/abc_foto.jpg")
     * @param string|null     $basename   Nome de exibição — presença força download (attachment)
     * @param object|null     $owner      Registro (Eloquent) dono do arquivo
     * @param bool            $attachment Modo anexo: baixa sempre, inclusive XML/SVG/HTML
     * @param int|string|null $user       Id do usuário que vai abrir (padrão: o da sessão)
     */
    function mad_download_url(string $path, ?string $basename = null, ?object $owner = null, bool $attachment = false, int|string|null $user = null): string
    {
        // Arquivo de campo com `public` (#244): o endereço público, fixo e sem
        // login — o mesmo que o site usa. Só imagem/PDF (o que a rota serve).
        if (str_starts_with($path, \Mad\Service\MadPublicUpload::PREFIX . '/')
            && \Mad\Service\MadPublicUpload::mimeFor($path) !== null
            && \Mad\Service\MadPublicUpload::isPublicPath($path)) {
            return \Mad\Service\MadPublicUpload::url($path, false);
        }

        $params = ['file' => $path];
        if ($basename !== null && $basename !== '') {
            $params['basename'] = $basename;
        }
        // Coberto pela assinatura: acrescentar `att=1` à mão invalida a URL.
        if ($attachment) {
            $params['att'] = 1;
        }
        if ($owner instanceof \Illuminate\Database\Eloquent\Model && $owner->exists
            && is_scalar($key = $owner->getKey()) && (string) $key !== '') {
            $params['own'] = rtrim(strtr(base64_encode(json_encode([get_class($owner), (string) $key])), '+/', '-_'), '=');
        }
        // Quem recebeu a URL (fw#713), coberto pela assinatura.
        $user = \Mad\Http\Controllers\MadDownloadController::recipient($user);
        if ($user !== null) {
            $params['u'] = $user;
        }

        try {
            if (function_exists('app') && app()->bound('url')) {
                // URL ASSINADA temporária (~6h): torna o path infalsificável e
                // não-enumerável. A rota mad.download roda 'signed:relative', que
                // rejeita (403) qualquer URL sem assinatura válida — assim um
                // usuário só consegue baixar arquivos cujas URLs assinadas a
                // página que ele pode ver renderizou (fecha o IDOR cross-tenant).
                // Assinatura RELATIVA (4º arg false) = host-agnóstica (funciona
                // atrás de proxy / com APP_URL divergente do host servido).
                // Com a base da requisição (app em subpasta, fórum #299): o
                // Laravel a tira do link relativo; a assinatura é sem ela.
                //
                // Validade em DEGRAU de 1 h: vence na hora cheia, de 6 a 7 h
                // depois. Com `agora + 6 h` cada renderização assinava outra URL
                // e o navegador baixava de novo a mesma mídia a cada atualização
                // da tela (23/11/2026: uma caixa de entrada que se atualiza a cada
                // ~20 s baixou 16 arquivos 2.475 vezes numa hora). Assim a URL
                // fica igual dentro da hora e o cache do navegador vale.
                $expires = (intdiv(now()->getTimestamp(), 3600) + 7) * 3600;

                return \Mad\Routing\RoutingDriver::withRequestBase(\Illuminate\Support\Facades\URL::temporarySignedRoute(
                    'mad.download',
                    \Illuminate\Support\Carbon::createFromTimestamp($expires),
                    $params,
                    false
                ));
            }
        } catch (\Throwable) {
            // sem container (render standalone) — cai no literal abaixo
        }

        return \Mad\Routing\RoutingDriver::basePath() . '/app/_mad-download?' . http_build_query($params);
    }
}

if (!function_exists('mad_preview_url')) {
    /**
     * URL para VER o arquivo na tela — a prévia dos campos de arquivo (fórum
     * #460): o PDF no `<iframe>` da janela de prévia, a imagem no `<img>`.
     *
     * É a URL de download SEM o nome de exibição: nome na URL é a ordem
     * "baixe" (attachment), e o `<iframe>` baixava o PDF em vez de mostrá-lo.
     * Só PDF e imagem (png, jpg, gif, webp) ganham prévia, os tipos que a rota
     * serve na tela com moldura só do próprio app; qualquer outro devolve ''
     * e fica só o Baixar. Assinada como o download, com o mesmo `$owner`.
     *
     * @param string      $path  Path relativo persistido pelo campo
     * @param object|null $owner Registro (Eloquent) dono do arquivo
     */
    function mad_preview_url(string $path, ?object $owner = null): string
    {
        if ($path === '' || \Mad\Http\Controllers\MadDownloadController::inlineMime($path) === null) {
            return '';
        }

        return mad_download_url($path, null, $owner);
    }
}

if (!function_exists('mad_public_url')) {
    /**
     * Endereço PÚBLICO (sem login, fixo) de um arquivo gravado por um campo de
     * upload com `public` (#244) — para `<img>` numa página do site, e-mail e
     * WhatsApp. Absoluto por padrão. Valor vazio, ou de campo sem `public`
     * (arquivo privado), devolve '': o arquivo privado nunca ganha endereço
     * público.
     */
    function mad_public_url(?string $path, bool $absolute = true): string
    {
        $path = trim((string) $path);
        if ($path === '' || !\Mad\Service\MadPublicUpload::isPublicPath($path)) {
            return '';
        }

        return \Mad\Service\MadPublicUpload::url($path, $absolute);
    }
}

if (!function_exists('mad_upload_is_file')) {
    /**
     * O valor persistido de um campo de arquivo aponta para algo servível?
     *
     * Substitui os gates is_file() das blades (image/avatar/signature-field),
     * que quebrariam com uploads em disco remoto (S3). Disco local (default
     * storage/app/mad): exists() via Storage. Disco custom (S3 etc): retorna
     * true para qualquer chave relativa plausível SEM tocar a rede — um
     * exists() remoto por campo renderizado viraria N round-trips por página;
     * valor dangling só rende um link 404, mesma UX de um path órfão.
     */
    function mad_upload_is_file(string $path): bool
    {
        if ($path === '') {
            return false;
        }
        // URL/data-uri ou path absoluto não são chaves de upload.
        if (preg_match('#^(https?:|data:)#i', $path) || $path[0] === '/' || preg_match('#^[a-zA-Z]:[/\\\\]#', $path)) {
            return false;
        }

        try {
            if (\Mad\Service\MadUploadStorage::usesCustomDisk()) {
                return true; // sem HEAD remoto por render
            }

            return \Mad\Service\MadUploadStorage::exists($path);
        } catch (\Throwable) {
            return false; // disco misconfigurado não pode derrubar o render
        }
    }
}

if (!function_exists('mad_upload_data_uri')) {
    /**
     * Imagem de upload como data URI, para `<img>` em documento PDF (o Dompdf
     * não lê o disco de uploads nem busca URL). Aceita a chave gravada pelo
     * campo Upload/Imagem, base64 com ou sem `data:`, URL http(s) (buscada
     * pelo app, sem rede interna), arquivo do app em `public/`
     * (`images/logo.png`) e `app:logo` (a logo do sistema). '' quando não é
     * imagem legível.
     */
    function mad_upload_data_uri(mixed $value): string
    {
        try {
            $src = \Mad\Doc\MadDocImage::src($value);
        } catch (\Throwable) {
            return '';
        }

        return str_starts_with($src, 'data:image/') ? $src : '';
    }
}

if (!function_exists('mad_blob_url')) {
    /**
     * URL para baixar um BLOB base64 guardado no banco (rota mad.blob).
     * model+col são validados contra config('mad.blob_downloads') no controller.
     *
     * Assinada como a de mad_download_url(): vence na hora cheia, de 6 a 7 h
     * depois, e a rota recusa a URL sem assinatura, vencida ou alterada. Só a
     * pessoa logada que montou a página a usa. Sem sessão e sem `$user`, serve a
     * qualquer pessoa logada que passe na lista e enxergue a linha.
     *
     * @param string          $model Nome curto (App\Models\*) ou FQCN do model
     * @param int|string      $id    PK da linha
     * @param string          $col   Coluna BLOB (base64)
     * @param string|null     $name  Nome de exibição do arquivo
     * @param int|string|null $user  Id do usuário que vai abrir (padrão: o da sessão)
     */
    function mad_blob_url(string $model, int|string $id, string $col, ?string $name = null, int|string|null $user = null): string
    {
        $params = ['model' => $model, 'id' => $id, 'col' => $col];
        if ($name !== null && $name !== '') {
            $params['name'] = $name;
        }
        $user = \Mad\Http\Controllers\MadDownloadController::recipient($user);
        if ($user !== null) {
            $params['u'] = $user;
        }

        try {
            if (function_exists('app') && app()->bound('url')) {
                $expires = (intdiv(now()->getTimestamp(), 3600) + 7) * 3600;

                return \Mad\Routing\RoutingDriver::withRequestBase(\Illuminate\Support\Facades\URL::temporarySignedRoute(
                    'mad.blob',
                    \Illuminate\Support\Carbon::createFromTimestamp($expires),
                    $params,
                    false
                ));
            }
        } catch (\Throwable) {
            // sem container (render standalone) — cai no literal abaixo
        }

        return \Mad\Routing\RoutingDriver::basePath() . '/app/_mad-blob?' . http_build_query($params);
    }
}
