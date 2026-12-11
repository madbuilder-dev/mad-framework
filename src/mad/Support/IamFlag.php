<?php

namespace Mad\Support;

use Illuminate\Contracts\Database\Query\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Mad\Security\OwnerAdmin;

/**
 * Leitura única das colunas de acesso 'Y'/'N' do IAM (fw#705): `active` do
 * usuário, da unidade, do vínculo, da empresa, da licença e do módulo,
 * `two_factor_enabled`, `access_restricted`, `unit_admin`...
 *
 * Cada tela comparava de um jeito (`== 'N'`, `!== 'Y'`, `<> 'N'`), e qualquer
 * valor fora do padrão ('n', '0', 'S', '', NULL, vindo do v4, de importação
 * ou de quem grava direto no banco) caía do lado ABERTO: usuário inativo
 * entrava, o 2FA com '1' era pulado.
 *
 * A regra, igual no PHP e no SQL:
 *  - ligado = um destes, sem espaços nas pontas e sem diferença de caixa:
 *    Y, S, 1, T, TRUE ({@see self::ON});
 *  - todo o resto é desligado, inclusive NULL e ''.
 *
 * Desligado é fechado para quem libera acesso (`active`) e é sem proteção para
 * quem liga proteção (`two_factor_enabled`): a proteção só liga com um valor
 * reconhecido. A migration 2026_12_11_000001 regrava os valores existentes
 * para 'Y'/'N' com esta mesma regra.
 *
 * Usuário: {@see userOn()} — a mesma regra, com a exceção do último
 * administrador com o campo em branco.
 */
final class IamFlag
{
    /** Valores que ligam (comparados depois de trim de espaços e maiúsculas). */
    public const ON = ['Y', 'S', '1', 'T', 'TRUE'];

    /** O valor ligado? */
    public static function on(mixed $value): bool
    {
        if ($value === null) {
            return false;
        }
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtoupper(trim((string) $value, ' ')), self::ON, true);
    }

    /** O valor desligado? (o contrário exato de {@see on()}) */
    public static function off(mixed $value): bool
    {
        return ! self::on($value);
    }

    /** 'Y' ou 'N', para gravar. */
    public static function normalize(mixed $value): string
    {
        return self::on($value) ? 'Y' : 'N';
    }

    /** Valor não preenchido: NULL ou só espaços. */
    public static function blank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value, ' ') === '');
    }

    /**
     * O USUÁRIO está ativo (pode entrar)? É `on($user->active)`, com UMA
     * exceção, decidida pelo dono (fw#705): o administrador do dono
     * ({@see OwnerAdmin::userId()}, login `admin` no grupo Administrador) com
     * `active` NÃO PREENCHIDO (NULL ou vazio) continua entrando enquanto
     * nenhum outro administrador (grupo Administrador ou login `admin`)
     * estiver ativo — senão o app ficaria sem ninguém para consertar o
     * cadastro. Fica um aviso no log, um por dia. Negativo explícito ('N',
     * 'n', '0', 'F', 'false'...) fecha sempre, até o último administrador.
     *
     * @param  object|array<string, mixed>  $user  model ou linha de mad_iam_user (id e active)
     */
    public static function userOn(object|array $user): bool
    {
        $active = is_array($user) ? ($user['active'] ?? null) : ($user->active ?? null);
        if (self::on($active)) {
            return true;
        }
        if (! self::blank($active)) {
            return false;
        }
        $id = (int) (is_array($user) ? ($user['id'] ?? 0) : ($user->id ?? 0));

        return $id > 0 && self::soleOwnerAdmin($id);
    }

    /** Contrário exato de {@see userOn()}. */
    public static function userOff(object|array $user): bool
    {
        return ! self::userOn($user);
    }

    /** Este id é o administrador do dono, sem nenhum outro administrador ativo? */
    private static function soleOwnerAdmin(int $id): bool
    {
        try {
            if (OwnerAdmin::userId() !== $id) {
                return false;
            }
            $db = DB::connection('iam');
            $otherActive = $db->table('mad_iam_user')
                ->where('id', '<>', $id)
                ->where(fn ($q) => $q
                    ->whereIn('id', $db->table('mad_iam_user_group')->where('group_id', OwnerAdmin::GROUP_ID)->select('user_id'))
                    ->orWhere('login', OwnerAdmin::LOGIN))
                ->tap(fn ($q) => self::whereOn($q, 'active'))
                ->exists();
            if ($otherActive) {
                return false;
            }
        } catch (\Throwable) {
            return false;
        }

        self::warnSoleOwnerAdmin($id);

        return true;
    }

    private static function warnSoleOwnerAdmin(int $id): void
    {
        try {
            if (! Cache::add('mad:iam:sole-admin-blank:' . $id, 1, 86400)) {
                return;
            }
        } catch (\Throwable) {
            // sem cache: avisa assim mesmo
        }
        Log::warning("[mad] IAM: o administrador está com 'Ativo' em branco e entrou por ser o único administrador ativo (fw#705). Marque-o como ativo no cadastro de usuários.", [
            'user_id' => $id,
        ]);
    }

    /**
     * Expressão SQL "ligado" para a coluna (já qualificada, se precisar):
     * `UPPER(LTRIM(RTRIM(col))) IN ('Y','S','1','T','TRUE')`. NULL fica de fora.
     */
    public static function sqlOn(BuilderContract|Relation $query, string $column): string
    {
        return 'UPPER(LTRIM(RTRIM(' . self::base($query)->getGrammar()->wrap($column) . '))) IN (' . self::sqlList() . ')';
    }

    /** Expressão SQL "desligado": NULL ou fora da lista. */
    public static function sqlOff(BuilderContract|Relation $query, string $column): string
    {
        $wrapped = self::base($query)->getGrammar()->wrap($column);

        return '(' . $wrapped . ' IS NULL OR UPPER(LTRIM(RTRIM(' . $wrapped . '))) NOT IN (' . self::sqlList() . '))';
    }

    /**
     * Filtra as linhas com a coluna ligada. Aceita query builder, builder do
     * Eloquent e relação (`$user->units()`, com a coluna do pivô qualificada).
     *
     * @template T of BuilderContract|Relation
     * @param  T  $query
     * @return T
     */
    public static function whereOn(BuilderContract|Relation $query, string $column): BuilderContract|Relation
    {
        $query->whereRaw(self::sqlOn($query, $column));

        return $query;
    }

    /**
     * @template T of BuilderContract|Relation
     * @param  T  $query
     * @return T
     */
    public static function whereOff(BuilderContract|Relation $query, string $column): BuilderContract|Relation
    {
        $query->whereRaw(self::sqlOff($query, $column));

        return $query;
    }

    private static function sqlList(): string
    {
        return "'" . implode("','", self::ON) . "'";
    }

    private static function base(BuilderContract|Relation $query): QueryBuilder
    {
        if ($query instanceof Relation) {
            $query = $query->getQuery();
        }
        if ($query instanceof EloquentBuilder) {
            $query = $query->getQuery();
        }

        return $query;
    }
}
