<?php

namespace Mad\Security;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Mad\Ui\MadUserError;

/**
 * Cada login é de um cadastro só, sem diferenciar maiúsculas nem os espaços das
 * pontas. A regra é do pacote e se liga ao modelo de usuário do aplicativo.
 *
 * Confere quando o cadastro é novo, quando o login muda nesta gravação e quando
 * o cadastro volta da lixeira. Salvar um cadastro sem mexer no login não
 * confere nada. Quem está na lixeira não ocupa o login.
 */
final class UniqueLogin
{
    private const MODEL = 'App\\Models\\Iam\\User';

    private const COLUMN = 'login';

    public static function listen(Dispatcher $events): void
    {
        $events->listen('eloquent.saving: ' . self::MODEL, [self::class, 'onSaving']);
    }

    /** @throws LoginTaken */
    public static function onSaving(Model $user): void
    {
        if (! $user->exists || $user->isDirty(self::COLUMN) || self::leavesTrash($user)) {
            self::check($user);
        }
    }

    /**
     * Chamado pelo `restore()` do HasMadSoftDeletes, que grava sem os eventos.
     *
     * @throws LoginTaken
     */
    public static function onRestoring(Model $model): void
    {
        if (is_a($model, self::MODEL)) {
            self::check($model);
        }
    }

    private static function check(Model $user): void
    {
        $login = $user->getAttribute(self::COLUMN);
        if (is_scalar($login) && self::taken($user, trim((string) $login))) {
            throw new LoginTaken(self::text());
        }
    }

    /** Existe OUTRO cadastro, fora da lixeira, com este login? Lê a tabela, sem os escopos do modelo. */
    private static function taken(Model $user, string $login): bool
    {
        if ($login === '') {
            return false;
        }

        $db     = $user->getConnection();
        $driver = $db->getDriverName();
        $param  = $driver === 'pgsql' ? 'CAST(? AS TEXT)' : '?';
        $query  = $db->table($user->getTable())->where(function ($w) use ($param, $login, $driver): void {
            $w->whereRaw('LOWER(TRIM(' . self::COLUMN . ")) = LOWER({$param})", [$login]);
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                $w->orWhere(self::COLUMN, $login); // o que a collation da coluna iguala
            }
        });
        if ($user->exists) {
            $query->where($user->getKeyName(), '<>', $user->getKey());
        }
        if (($trash = self::trashColumn($user)) !== null) {
            $query->whereNull($trash);
        }

        return $query->exists();
    }

    private static function leavesTrash(Model $user): bool
    {
        $trash = self::trashColumn($user);

        return $trash !== null
            && $user->getRawOriginal($trash) !== null
            && $user->getAttribute($trash) === null;
    }

    private static function trashColumn(Model $user): ?string
    {
        $column = method_exists($user, 'getDeletedAtColumn') ? $user->getDeletedAtColumn() : null;

        return is_string($column) && $column !== '' ? $column : null;
    }

    /** Página aberta por quem ainda não entrou: o texto não diz que o login existe. */
    private static function text(): string
    {
        $request = app()->bound('request') ? app('request') : null;
        $visitor = $request !== null && $request->hasSession() && ! $request->session()->get('userid');

        return $visitor ? MadUserError::friendly() : mad_t('mad.form.login_taken');
    }
}
