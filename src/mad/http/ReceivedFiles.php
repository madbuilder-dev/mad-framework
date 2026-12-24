<?php

namespace Mad\Http;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Os arquivos do pedido no formato que as ações esperam: campo vazio chega
 * vazio, sozinho, em lista ou em grupo. O arquivo acima do limite continua, com
 * o nome e o código do erro, para o aviso ao usuário.
 */
final class ReceivedFiles
{
    /**
     * Pedidos já passados por {@see apply()}: uma vez por pedido, para o arquivo
     * continuar no campo depois do `move()`.
     *
     * @var \WeakMap<Request, true>|null
     */
    private static ?\WeakMap $applied = null;

    /**
     * Um arquivo, uma lista ou um grupo (`doc[frente]`, `itens[0][foto]`) com o
     * campo vazio no formato dele: `null` no arquivo único e na chave do grupo;
     * fora da lista, na lista.
     */
    public static function only(mixed $files): mixed
    {
        if ($files instanceof UploadedFile) {
            return self::one($files);
        }
        if (! is_array($files)) {
            return $files;
        }

        $kept = array_map(self::only(...), $files);
        $isGroup = array_filter(array_keys($files), is_string(...)) !== [];

        return $isGroup ? $kept : array_filter($kept);
    }

    /**
     * Aplica {@see only()} ao pedido inteiro: vale para `$request->file()`,
     * `allFiles()`, `all()` e a validação, em qualquer rota.
     */
    public static function apply(Request $request): void
    {
        self::$applied ??= new \WeakMap();
        if (isset(self::$applied[$request])) {
            return;
        }
        self::$applied[$request] = true;

        $sent = $request->files->all();
        $kept = array_map(self::only(...), $sent);
        if ($kept === $sent) {
            return;
        }

        // Direto na propriedade: o set() do FileBag reinterpreta as listas.
        (function () use ($kept): void {
            $this->parameters = $kept;
        })->call($request->files);
        // O Laravel guarda a primeira conversão dos arquivos.
        (function (): void {
            $this->convertedFiles = null;
        })->call($request);
    }

    private static function one(UploadedFile $file): ?UploadedFile
    {
        if ($file->isValid()) {
            return $file;
        }
        if ($file->getError() === UPLOAD_ERR_OK) {
            return null;
        }
        if ($file->getPathname() === '') {
            return $file;
        }

        return new UploadedFile('', $file->getClientOriginalPath(), $file->getClientMimeType(), $file->getError());
    }
}
