<?php

namespace Mad\Grid;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Mad\Security\PermissionGate;

/**
 * Quantidade de registros da tela de dentro em cada linha da listagem
 * (`<mad-row-expand show-count>`, fórum #659).
 *
 * O número é o total que a tela de dentro mostraria ao abrir naquela linha, com
 * os filtros dela, a permissão e os escopos de quem está vendo. A página inteira
 * sai de uma consulta só. Quando não dá para garantir, não há número: nunca um
 * palpite.
 *
 * Quem descobre a consulta é {@see RowCountProbe}; quem junta, {@see RowCountQuery}.
 *
 * @internal
 */
final class RowCount
{
    /** Acima disto a página sai sem números. */
    public const MAX_ROWS = 200;

    /** Segundos para abrir a tela de dentro em todas as linhas da página. */
    public const MAX_SECONDS = 0.5;

    /**
     * O que a listagem de dentro pode reescrever e que muda quantas linhas ela
     * mostra: com qualquer um deles a consulta padrão deixa de dizer o total.
     */
    private const OWN_LOADING = [
        'show', 'render', 'query', 'loadData', '_autoQuery', '_runQuery', '_buildQuery', '_normalizeRows', '_buildRows',
        '_renderInlineGrid', '_applyOnSearch', '_applySearch',
    ];

    /**
     * Preenche `$act->rowCounts` com o número de cada linha que puder ter um.
     *
     * @param list<array<string, mixed>> $rows
     */
    public static function fill(GridAction $act, array $rows, string $idField): void
    {
        $act->rowCounts = [];
        if ($rows === [] || RowCountProbe::active() !== null || $act->permMode() !== 'allow') {
            return;
        }
        $class = $act->navClass;
        $probe = null;
        try {
            // Em transação do app, erro nosso (o cache no banco, por exemplo) não a derruba.
            $act->rowCounts = RowCountTransactions::around(static function () use ($act, $rows, $idField, &$class, &$probe): array {
                $class = self::screen($act->navClass);

                return $class !== null && PermissionGate::canAccess($class, 'show')
                    ? self::count($act, $class, $rows, $idField, $probe)
                    : [];
            });
        } catch (RowCountNotRestored $e) {
            throw $e;
        } catch (\Throwable $e) {
            // O número é um extra: sem ele a listagem abre como sempre.
            $act->rowCounts = [];
            self::giveUp((string) $class, $e, $probe);
        }
    }

    /** A classe da tela de dentro; o `target` do Blade é o nome curto. */
    private static function screen(string $name): ?string
    {
        $class = class_exists($name) ? $name : \Mad\Registry\ControlRegistry::resolve($name);

        return $class !== null && class_exists($class) ? (new \ReflectionClass($class))->getName() : null;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, int>
     */
    private static function count(GridAction $act, string $class, array $rows, string $idField, ?RowCountProbe &$probe): array
    {
        self::assertCountable($act, $class, count($rows));

        $params = [];
        foreach (array_values($rows) as $i => $row) {
            $id = $row[$idField] ?? $row['id'] ?? $i;
            if (!is_scalar($id) || !$act->isVisible($row)) {
                continue;
            }
            $one = $act->getTransformed($row);
            $params[(string) $id] = $one->navRequest($row[$one->idField] ?? $id, $row);
        }
        if ($params === []) {
            return [];
        }

        $probe = new RowCountProbe($class, (string) ($act->navRowOpts['embed'] ?? 'row'));
        $out   = [];
        $found = RowCountQuery::count($probe->queries($params, self::MAX_SECONDS));
        $max   = $probe->max();
        foreach ($found as $id => $count) {
            if ($count !== null && ($max === null || $count <= $max)) {
                $out[(string) $id] = $count;
            }
        }

        return $out;
    }

    private static function giveUp(string $class, \Throwable $e, ?RowCountProbe $probe): void
    {
        try {
            RowCountTransactions::around(static function () use ($class, $e, $probe): void {
                $known = $e instanceof RowCountRefused;
                if ($known && $e->lasting) {
                    RowCountSource::refuse($class, $e->rule, $probe?->views() ?? []);
                }
                // Só o tipo do erro: a mensagem dele pode trazer valor.
                self::log($class, $known ? $e->rule : 'a contagem falhou (' . $e::class . ')');
            });
        } catch (RowCountNotRestored $e) {
            throw $e;
        } catch (\Throwable) {
            // Sem cache não há onde anotar.
        }
    }

    private static function assertCountable(GridAction $act, string $class, int $rows): void
    {
        if ($rows > self::MAX_ROWS) {
            throw new RowCountRefused('linhas demais na página');
        }
        if (!is_subclass_of($class, MadDataGrid::class) || ($act->navMethod ?: 'show') !== 'show') {
            throw new RowCountRefused('a tela não é uma listagem');
        }
        foreach (self::OWN_LOADING as $method) {
            if (!method_exists($class, $method)) {
                continue;
            }
            $ref = (new \ReflectionMethod($class, $method));
            if (!RowCountSource::isPackage($ref->getDeclaringClass()->getName(), (string) $ref->getFileName())) {
                throw new RowCountRefused('a tela carrega os registros por conta própria (' . $method . ')');
            }
        }
        $calls = RowCountSource::forbidden($class);
        if ($calls !== null) {
            throw new RowCountRefused('o código da tela usa ' . $calls);
        }
        $known = RowCountSource::refusal($class);
        if ($known !== null) {
            throw new RowCountRefused($known);
        }
    }

    /** O número como aparece ao lado do chevron. */
    public static function text(int $count): string
    {
        return number_format($count, 0, '', str_starts_with((string) app()->getLocale(), 'en') ? ',' : '.');
    }

    /** O nome do botão para o leitor de tela. */
    public static function label(string $label, ?int $count): string
    {
        return $count === null
            ? $label
            : mad_t('mad.grid.expand_count_' . match ($count) { 0 => 'none', 1 => 'one', default => 'many' }, [
                'label' => $label, 'count' => self::text($count),
            ]);
    }

    /** Só o nome da tela e a regra: nem SQL, nem valor, nem quem estava vendo. Uma vez por hora. */
    private static function log(string $class, string $rule): void
    {
        if (Cache::add('mad_row_count_log:' . md5($class . '|' . $rule), 1, 3600)) {
            Log::info('Linha expansível sem a quantidade de registros', ['tela' => $class, 'regra' => $rule]);
        }
    }
}
