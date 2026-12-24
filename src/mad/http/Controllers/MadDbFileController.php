<?php

namespace Mad\Http\Controllers;

use Illuminate\Http\Request;
use Mad\Security\PermissionGate;
use Mad\Security\VisibleFor;
use Mad\Service\MadDbFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * MadDbFileController — entrega o arquivo guardado numa coluna do banco (campo
 * com `storage="db"`), rota mad.db-file.
 *
 * O endereço é montado só pelo servidor ({@see MadDbFile::url()}) e assinado.
 * A cada pedido confere: a pessoa logada é a que recebeu o endereço; ela tem
 * acesso à tela e ao campo ("Visível para"); e enxerga o registro, buscado pelo
 * Model com as regras de empresa e unidade. O conteúdo é lido na hora.
 *
 * Baixar sai sempre como anexo. Na tela (`ver`) abrem só PDF e imagem,
 * reconhecidos pelo conteúdo.
 */
class MadDbFileController
{
    public function __invoke(Request $request): Response
    {
        $user = MadDownloadController::recipient();
        $what = MadDbFile::unpack((string) $request->query('f', ''));
        if ($user === null || $what === null || !hash_equals((string) $request->query('u', ''), $user)) {
            abort(403);
        }
        if (isset($what['t']) && !PermissionGate::canAccess((string) $what['t'])) {
            abort(403);
        }
        if (isset($what['v']) && !VisibleFor::allowsAll($what['v'])) {
            abort(403);
        }

        $ref    = $what['r'];
        $record = MadDbFile::record($ref);
        if ($record === null) {
            abort(403);
        }
        $value = MadDbFile::text($record->getAttribute((string) ($ref['f'] ?? '')));
        if ($value === '') {
            abort(404);
        }
        $nameColumn = (string) ($ref['n'] ?? '');
        $name       = $nameColumn !== '' ? $record->getAttribute($nameColumn) : null;

        // A coluna guarda o caminho de um arquivo do disco de uploads (campo que
        // já foi storage="disk"): quem entrega, com as conferências dele, é o mad.download.
        if (MadDbFile::isStoredPath($value)) {
            $url = $request->boolean('ver') ? mad_preview_url($value, $record) : '';

            return redirect($url !== '' ? $url : mad_download_url($value, MadDbFile::label($name ?: $value), $record));
        }

        $bytes  = MadDbFile::bytes($value);
        $type   = MadDbFile::inlineType($bytes);
        $inline = $request->boolean('ver') && $type !== '';
        $label  = MadDbFile::label($name, $type);

        $response = new Response($bytes, 200, [
            'Content-Type'            => $inline ? $type : 'application/octet-stream',
            'X-Content-Type-Options'  => 'nosniff',
            'Content-Security-Policy' => $inline ? "frame-ancestors 'self'" : "sandbox; default-src 'none'",
        ]);
        if ($inline) {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        }
        $ascii = trim((string) preg_replace('/[^\x20-\x7e]|[%"]/', '_', \Illuminate\Support\Str::ascii($label)));
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            $inline ? 'inline' : 'attachment',
            str_replace('%', '_', $label),
            $ascii !== '' ? $ascii : 'arquivo'
        ));
        // Cada abertura passa pelas conferências acima.
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
