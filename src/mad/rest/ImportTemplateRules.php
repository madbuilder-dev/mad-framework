<?php

namespace Mad\Rest;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Mad\Security\PermissionGate;
use Mad\Service\MadUploadStorage;
use Mad\Ui\MadForbidden;
use ReflectionMethod;
use WeakMap;

/**
 * ImportTemplateRules — as regras dos modelos de importação do app: a API deles
 * (`App\Http\Controllers\Sys\ImportTemplateApiController`) segue as telas, e o
 * arquivo de exemplo acompanha o modelo.
 *
 * Vale só para essa classe, e o `authorize()` escrito nela decide sozinho.
 */
final class ImportTemplateRules
{
    /** Nomes fixos: o pacote não depende de classe do app. */
    private const CONTROLLER = 'App\\Http\\Controllers\\Sys\\ImportTemplateApiController';

    private const MODEL = 'App\\Models\\Sys\\ImportTemplate';

    /** As mesmas telas que leem e gravam o modelo. */
    private const SCREEN_READ = 'DataImportDashboard';

    private const SCREEN_WRITE = 'DataImportTemplateForm';

    /** Campos que a tela e o servidor preenchem. */
    private const SERVER_FIELDS = ['created_by', 'csv_model_path'];

    /** Pasta do disco de uploads com os arquivos de exemplo. */
    private const FOLDER = 'uploads/import_templates/';

    /** @var WeakMap<Model, string>|null registro sendo excluído → arquivo dele */
    private static ?WeakMap $files = null;

    /** O controller é o dos modelos de importação e não tem `authorize()` próprio? */
    public static function applies(ApiResourceController $controller): bool
    {
        return $controller::class === self::CONTROLLER
            && (new ReflectionMethod($controller, 'authorize'))->class === ApiResourceController::class;
    }

    /** Ler exige a tela da lista; criar, alterar e excluir, a do formulário. */
    public static function authorize(ApiResourceController $controller, string $action): void
    {
        if (! self::applies($controller)) {
            return;
        }
        $screen = in_array($action, ['index', 'show'], true) ? self::SCREEN_READ : self::SCREEN_WRITE;
        if (! PermissionGate::canAccess($screen)) {
            abort(403, MadForbidden::message());
        }
    }

    /**
     * O corpo do pedido sem os campos que a tela e o servidor preenchem.
     *
     * @param  array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public static function payload(ApiResourceController $controller, array $payload): array
    {
        return self::applies($controller) ? array_diff_key($payload, array_flip(self::SERVER_FIELDS)) : $payload;
    }

    /**
     * Excluir o modelo apaga o arquivo de exemplo, que mora na pasta deles.
     * Registrado no boot do pacote: roda antes do `deleting` do Model do app.
     */
    public static function listen(Dispatcher $events): void
    {
        $events->listen('eloquent.deleting: ' . self::MODEL, static function (Model $template): void {
            self::beforeDelete($template);
        });
        $events->listen('eloquent.deleted: ' . self::MODEL, static function (Model $template): void {
            self::afterDelete($template);
        });
    }

    private static function beforeDelete(Model $template): void
    {
        $attributes = $template->getAttributes();
        $path = (string) ($attributes['csv_model_path'] ?? '');
        if ($path === '') {
            return;
        }

        $key = self::keyOf($path);
        if ($key === null || ! self::staysInFolder($path, $key)) {
            // Só nesta instância, que está saindo: o Model não acha o que apagar.
            $attributes['csv_model_path'] = null;
            $template->setRawAttributes($attributes);

            return;
        }

        self::$files ??= new WeakMap();
        self::$files[$template] = $key;
    }

    /** O Model que ainda procura o arquivo fora do disco de uploads o deixava lá. */
    private static function afterDelete(Model $template): void
    {
        $key = self::$files[$template] ?? null;
        if ($key === null) {
            return;
        }
        unset(self::$files[$template]);
        if ($template->exists) {
            return; // foi para a lixeira: o registro ainda usa o arquivo
        }

        try {
            if (MadUploadStorage::exists($key)) {
                MadUploadStorage::delete($key);
            }
        } catch (\Throwable $e) {
            error_log('[ImportTemplateRules] o arquivo de exemplo não foi apagado: ' . $e->getMessage());
        }
    }

    /**
     * O caminho gravado (chave do disco, ou absoluto dentro do app) como chave
     * da pasta dos modelos; null quando não é dela.
     */
    private static function keyOf(string $path): ?string
    {
        $path = str_replace('\\', '/', $path);
        $base = rtrim(str_replace('\\', '/', base_path()), '/') . '/';
        if (str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        if (! str_starts_with($path, self::FOLDER) || preg_match('/[\x00-\x1f]/', $path) === 1) {
            return null;
        }
        $rest = explode('/', substr($path, strlen(self::FOLDER)));

        return array_intersect($rest, ['', '.', '..']) === [] ? $path : null;
    }

    /** O arquivo de verdade (atalhos resolvidos) está na pasta dos modelos? */
    private static function staysInFolder(string $path, string $key): bool
    {
        $folder = rtrim(self::FOLDER, '/');
        $roots = [base_path($folder), public_path($folder), $folder];
        $files = [$path];
        try {
            $disk = Storage::disk(MadUploadStorage::diskName());
            if ((string) config('filesystems.disks.' . MadUploadStorage::diskName() . '.driver', 'local') === 'local') {
                $roots[] = $disk->path($folder);
                $files[] = $disk->path($key);
            }
        } catch (\Throwable) {
            // disco mal configurado: vale a conferência do caminho gravado
        }

        $roots = array_filter(array_map(static fn (string $dir) => realpath($dir), $roots));
        foreach ($files as $file) {
            if (! file_exists($file) && ! is_link($file)) {
                continue;
            }
            $real = realpath($file);
            $inside = $real !== false && array_filter(
                $roots,
                static fn (string $root): bool => str_starts_with($real, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR),
            ) !== [];
            if (! $inside) {
                return false;
            }
        }

        return true;
    }
}
