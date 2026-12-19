<?php

namespace Mad\Grid;

use Illuminate\Database\Eloquent\Model;

/**
 * A cópia de registros, uma só para as três ações que duplicam (fórum #614):
 *
 *  - o lote `<mad-bulk-action preset="duplicate">` (uma cópia de cada marcado);
 *  - a linha `<mad-act preset="duplicate">` (a cópia do registro da linha);
 *  - o botão `<mad-btn duplicate>` do formulário (copia o registro aberto e abre
 *    a cópia, sem gravar).
 *
 * Mesma regra nas três: `replicate()` sem a chave, `reset` de volta ao padrão do
 * Model (ou ao do banco), `mark` com o sufixo " (cópia)" cabendo na coluna e
 * `with` copiando os itens HasMany com a chave estrangeira apontada para a cópia.
 * Os helpers da listagem (MadDataGrid) delegam para cá.
 */
final class MadBulkCopy
{
    /** Valor de `reset`/`mark`/`with` que o servidor confere contra o Model. */
    private static function logSafe(string $value): string
    {
        return (string) preg_replace('/[^A-Za-z0-9_\-.:{}>]/', '?', substr($value, 0, 64));
    }

    /**
     * Colunas da tabela do model, por nome em minúsculas (informação do
     * `Schema::getColumns()`), ou null sem acesso ao catálogo.
     *
     * @return array<string, array<string, mixed>>|null
     */
    public static function tableColumns(string $model): ?array
    {
        try {
            $m    = new $model();
            $cols = \Illuminate\Support\Facades\Schema::connection($m->getConnectionName())->getColumns($m->getTable());
        } catch (\Throwable $e) {
            return null;
        }
        $out = [];
        foreach ($cols as $c) {
            if (isset($c['name'])) {
                $out[strtolower((string) $c['name'])] = $c;
            }
        }

        return $out === [] ? null : $out;
    }

    /** A coluna guarda texto (char/varchar/text…)? */
    public static function isTextColumn(array $info): bool
    {
        $type = strtolower((string) ($info['type_name'] ?? $info['type'] ?? ''));

        return (bool) preg_match('/char|text|string|clob/', $type);
    }

    /** Tamanho máximo da coluna de texto ("varchar(60)" → 60), ou null. */
    public static function columnLength(array $info): ?int
    {
        return preg_match('/\(\s*(\d+)\s*\)/', (string) ($info['type'] ?? ''), $m) ? max(1, (int) $m[1]) : null;
    }

    /** "Pedido 12" + " (cópia)" cabendo em `$max` caracteres (corta o texto, não o sufixo). */
    public static function withSuffix(string $text, string $suffix, ?int $max): string
    {
        if ($max === null || mb_strlen($text . $suffix) <= $max) {
            return $text . $suffix;
        }
        $room = $max - mb_strlen($suffix);

        return $room > 0 ? rtrim(mb_substr($text, 0, $room)) . $suffix : mb_substr($text, 0, $max);
    }

    /**
     * `with="itens"`: o nome é uma relação hasMany declarada no Model do app?
     * Confere ANTES de chamar o método — `with="delete"` (método do Eloquent)
     * ou um método com parâmetro não são relação e nunca são chamados.
     */
    public static function hasManyRelation(\Illuminate\Database\Eloquent\Model $m, string $name): bool
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) || !method_exists($m, $name)) {
            return false;
        }
        try {
            $rm = new \ReflectionMethod($m, $name);
        } catch (\ReflectionException $e) {
            return false;
        }
        if (!$rm->isPublic() || $rm->isStatic() || $rm->getNumberOfRequiredParameters() > 0
            || str_starts_with($rm->getDeclaringClass()->getName(), 'Illuminate\\')) {
            return false;
        }
        // Só chama o método quando ele SE DECLARA relação: retorno tipado
        // HasMany (o que o gerador escreve) ou, sem tipo, `hasMany(` no corpo.
        $type = $rm->getReturnType();
        if ($type !== null) {
            if (!$type instanceof \ReflectionNamedType || $type->isBuiltin()
                || !is_a($type->getName(), \Illuminate\Database\Eloquent\Relations\HasMany::class, true)) {
                return false;
            }
        } elseif (!static::_bulkBodyHasMany($rm)) {
            return false;
        }
        try {
            return $m->$name() instanceof \Illuminate\Database\Eloquent\Relations\HasMany;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * A cópia de `$record`, sem gravar: `replicate()` (sai a chave), `reset`
     * de volta ao padrão do Model (`$attributes`) ou, sem ele, fora do
     * INSERT, e `mark` com o sufixo " (cópia)" cabendo na coluna. A mesma
     * regra para o lote (que grava) e para o formulário (que só mostra).
     *
     * @param array{mark:string, markMax:?int, reset:list<string>, with:list<string>} $plan
     */
    public static function copyOf(\Illuminate\Database\Eloquent\Model $record, array $plan, string $suffix): \Illuminate\Database\Eloquent\Model
    {
        $copy     = $record->replicate();
        $defaults = (new ($record::class)())->getAttributes();
        foreach ($plan['reset'] as $col) {
            if (array_key_exists($col, $defaults)) {
                $copy->setAttribute($col, $defaults[$col]);
            } else {
                $copy->offsetUnset($col);
            }
        }
        $mark = (string) $plan['mark'];
        if ($mark !== '' && $copy->getAttribute($mark) !== null && (string) $copy->getAttribute($mark) !== '') {
            $copy->setAttribute($mark, self::withSuffix((string) $copy->getAttribute($mark), $suffix, $plan['markMax']));
        }

        return $copy;
    }

    /**
     * O plano de `preset="duplicate"` (mark/reset/with) conferido contra o Model,
     * ou o aviso de recusa (string). Mesma conferência do lote, para a linha e o
     * formulário.
     *
     * @param array<string,mixed> $cfg
     * @return array{mark:string, markMax:?int, reset:list<string>, with:list<string>}|string
     */
    public static function planDuplicate(array $cfg, string $model, string $owner): array|string
    {
        $refuse = function (string $why) use ($model, $owner): string {
            \Illuminate\Support\Facades\Log::warning(
                'MadDataGrid: ação em lote recusada — ' . $why . ' (' . $owner . ', ' . $model . ').'
            );

            return __('grid.bulk_unavailable');
        };

        $cols = self::tableColumns($model);
        if ($cols === null) {
            return $refuse('não foi possível ler as colunas da tabela');
        }
        $m    = new $model();
        $mark = (string) ($cfg['mark'] ?? '');
        $max  = null;
        if ($mark !== '') {
            $info = $cols[strtolower($mark)] ?? null;
            if ($info === null || $mark === $m->getKeyName() || !self::isTextColumn($info)) {
                return $refuse('mark="' . self::logSafe($mark) . '" não é coluna de texto');
            }
            $max = self::columnLength($info);
        }
        $reset = [];
        foreach ((array) ($cfg['reset'] ?? []) as $col) {
            $col = (string) $col;
            if (!isset($cols[strtolower($col)]) || $col === $m->getKeyName()) {
                return $refuse('reset="' . self::logSafe($col) . '" não é coluna');
            }
            $reset[] = $col;
        }
        $with = [];
        foreach ((array) ($cfg['with'] ?? []) as $rel) {
            $rel = (string) $rel;
            if (!self::hasManyRelation($m, $rel)) {
                return $refuse('with="' . self::logSafe($rel) . '" não é relação hasMany do model');
            }
            $with[] = $rel;
        }

        return ['mark' => $mark, 'markMax' => $max, 'reset' => $reset, 'with' => $with];
    }

    /**
     * Grava UMA cópia numa transação com os itens de `with`. Devolve false quando
     * o `saving`/`creating` do Model recusa; um item recusado desfaz a cópia
     * inteira (lança DomainException, que quem chama trata como recusa).
     *
     * @param array{mark:string, markMax:?int, reset:list<string>, with:list<string>} $plan
     */
    public static function saveCopy(Model $record, array $plan, string $suffix): bool
    {
        return $record->getConnection()->transaction(function () use ($record, $plan, $suffix): bool {
            $copy = self::copyOf($record, $plan, $suffix);
            if ($copy->save() === false) {
                return false;   // `saving`/`creating` do Model recusou
            }
            foreach ($plan['with'] as $rel) {
                foreach ($record->$rel()->get() as $child) {
                    if ($copy->$rel()->save($child->replicate()) === false) {
                        // O item recusou (`saving` do Model): desfaz a
                        // cópia inteira — motivo "recusado".
                        throw new \DomainException('bulk duplicate: item refused');
                    }
                }
            }

            return true;
        });
    }
}
