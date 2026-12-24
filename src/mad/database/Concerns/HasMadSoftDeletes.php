<?php

namespace Mad\Database\Concerns;

/**
 * HasMadSoftDeletes
 *
 * Soft delete condicional: ativo apenas quando o model define a coluna.
 * Global scope 'madSoftDelete' filtra registros marcados; delete() marca a
 * coluna (e autoria) em vez de remover a linha.
 *
 * Remapeamento — precedência: const legada → $madAudit → prop → null (= hard delete).
 * Recomendado (mesmo mapa de HasMadAudit; chave lógica => coluna real, false = desliga):
 *   protected array $madAudit = [
 *       'deleted_at'         => 'removido_em',
 *       'deleted_by'         => 'removido_por',
 *       'deleted_by_user_id' => 'removido_por_user_id',
 *   ];
 *
 * Forma antiga (fallback; null = hard delete, comportamento padrão):
 *   protected ?string $deletedAtColumn = 'deleted_at'; // ...deletedByColumn, etc.
 *
 * Exclusão de verdade, com a lixeira configurada: `$registro->forceDelete()`.
 * `restore()` traz de volta junto as filhas (com lixeira, `on delete cascade`)
 * que foram para a lixeira na mesma exclusão (fw#643).
 *
 * Constantes legadas (DELETEDAT, DELETED_BY, DELETED_BY_USER_ID) têm
 * precedência (compat). Nome do scope idêntico ao legado ('madSoftDelete')
 * para withoutGlobalScope() funcionar igual nos dois mundos.
 */
trait HasMadSoftDeletes
{
    public static function bootHasMadSoftDeletes(): void
    {
        // Coluna com a tabela (ou o alias) do FROM na frente: com JOIN (onSearch
        // da tela), uma tabela ligada que também tenha `deleted_at` deixava o
        // WHERE ambíguo.
        static::addGlobalScope('madSoftDelete', function ($builder) {
            $col = $builder->getModel()->getDeletedAtColumn();
            if ($col) {
                $builder->getQuery()->whereNull(\Mad\Database\QuerySource::qualifyOwn($builder, $col));
            }
        });
    }

    public function getDeletedAtColumn()       { return $this->madSoftDeleteColumn('DELETEDAT', 'deleted_at', 'deletedAtColumn'); }
    public function getDeletedByColumn()       { return $this->madSoftDeleteColumn('DELETED_BY', 'deleted_by', 'deletedByColumn'); }
    public function getDeletedByUserIdColumn() { return $this->madSoftDeleteColumn('DELETED_BY_USER_ID', 'deleted_by_user_id', 'deletedByUserIdColumn'); }

    /**
     * Resolve o nome real de uma coluna de soft delete.
     * Precedência: const legada → $madAudit[$mapKey] → propriedade legada → null.
     * Em $madAudit, valor `false` (ou `null`) desliga explicitamente a coluna.
     */
    protected function madSoftDeleteColumn(string $const, string $mapKey, string $property): ?string
    {
        $class = static::class;
        if (defined("{$class}::{$const}")) {
            return constant("{$class}::{$const}");
        }
        if (property_exists($this, 'madAudit') && array_key_exists($mapKey, $this->madAudit)) {
            $mapped = $this->madAudit[$mapKey];
            return ($mapped === false || $mapped === null) ? null : $mapped;
        }
        if (property_exists($this, $property) && isset($this->{$property})) {
            return $this->{$property};
        }
        return null;
    }

    /** Dentro de {@see forceDelete()}: a exclusão tira a linha do banco, mesmo com a lixeira. */
    protected bool $madIsForceDeleting = false;

    /**
     * Exclui DE VERDADE, mesmo com a coluna da lixeira configurada (fórum #274):
     * a linha sai do banco, com os eventos `deleting`/`deleted` de sempre. No
     * `deleting`, {@see isForceDeleting()} diz que é essa exclusão — é por ele
     * que o Model gerado leva junto (ou solta) as filhas só aqui, e não quando
     * o registro vai para a lixeira.
     */
    public function forceDelete(): ?bool
    {
        $this->madIsForceDeleting = true;
        try {
            return $this->delete();
        } finally {
            $this->madIsForceDeleting = false;
        }
    }

    /** A exclusão em curso é a de verdade ({@see forceDelete()})? */
    public function isForceDeleting(): bool
    {
        return $this->madIsForceDeleting;
    }

    /** Soft delete quando a coluna está configurada; senão delega ao Eloquent. */
    protected function performDeleteOnModel()
    {
        $col = $this->getDeletedAtColumn();
        if (!$col || $this->madIsForceDeleting) {
            return parent::performDeleteOnModel();
        }

        $set = [$col => date($this->madSoftDeleteDateMask())];
        if ($c = $this->getDeletedByColumn())       { $set[$c] = $this->madSoftDeleteSessionValue('login'); }
        if ($c = $this->getDeletedByUserIdColumn()) { $set[$c] = $this->madSoftDeleteSessionValue('userid'); }

        $this->setKeysForSaveQuery($this->newModelQuery())->update($set);

        foreach ($set as $key => $value) {
            $this->setAttribute($key, $value);
        }
        $this->syncOriginal();
    }

    public function restore(): static
    {
        $col = $this->getDeletedAtColumn();
        if (!$col) {
            throw new \RuntimeException('Soft delete não está ativo em ' . static::class);
        }

        \Mad\Security\UniqueLogin::onRestoring($this);

        // As filhas que foram junto para a lixeira na MESMA exclusão voltam
        // junto, na mesma transação (fw#643). A marca é lida antes de a
        // coluna ser apagada.
        $mark = \Mad\Ui\MadRecordInUse::trashMark($this);
        $this->getConnection()->transaction(function () use ($col, $mark) {
            $this->setKeysForSaveQuery($this->newModelQuery())->update([$col => null]);
            \Mad\Ui\MadRecordInUse::restoreAlong($this, $mark);
        });
        $this->setAttribute($col, null);
        $this->syncOriginal();

        return $this;
    }

    public function trashed(): bool
    {
        $col = $this->getDeletedAtColumn();
        return $col !== null && $this->getAttribute($col) !== null;
    }

    public static function withTrashed()
    {
        return static::query()->withoutGlobalScope('madSoftDelete');
    }

    public static function onlyTrashed()
    {
        $query = static::query()->withoutGlobalScope('madSoftDelete');
        $col = $query->getModel()->getDeletedAtColumn();
        if ($col) {
            $query->whereNotNull(\Mad\Database\QuerySource::qualifyOwn($query, $col));
        }
        return $query;
    }

    protected function madSoftDeleteSessionValue(string $key)
    {
        try {
            return app()->bound('session') ? session($key) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    protected function madSoftDeleteDateMask(): string
    {
        try {
            $driver = $this->getConnection()->getDriverName();
        } catch (\Throwable) {
            $driver = '';
        }
        return $driver === 'sqlsrv' ? 'Ymd H:i:s' : 'Y-m-d H:i:s';
    }
}
