<?php

namespace Mad\Security;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Mad\Support\MadCache;

/**
 * A conta da sessão, conferida com o cadastro de usuários do framework.
 *
 *  1. **Só responde sim sem cadastro, com `active` exatamente 'N' ou com a linha
 *     na lixeira do Model.** `active` vazio e nulo não contam: nem todo app os
 *     recusa no login, como faz o {@see \Mad\Support\IamFlag::userOn()}.
 *  2. **Só a sessão do login do framework**, que sempre grava `programs`. App com
 *     tabela ou Model de usuários próprio fica de fora, e também a sessão de um
 *     login do cliente (um portal), em que `userid` é de outro cadastro.
 *  3. **Leitura que falha responde não.** Fica um registro no log, sem a mensagem
 *     do erro ({@see reportFailure()}).
 *  4. **Uma leitura por pedido.** A linha lida serve também à conferência do
 *     login social ({@see SocialAccountLink::sessionEnded()}).
 *
 * No "Entrar como" há uma segunda conta, a de quem entrou
 * ({@see impersonatorEnded()}).
 *
 * @internal usado pelo mad.auth
 */
final class SessionAccount
{
    private const CONN = 'iam';

    private const TABLE = 'mad_iam_user';

    /** Intervalo mínimo entre dois registros de falha, em segundos. */
    private const REPORT_EVERY = 600;

    private const REPORT_KEY = 'mad:session-account:read-failed';

    /** A conta da sessão deixou de valer? */
    public static function ended(): bool
    {
        try {
            if (! session('logged') || ! self::isFrameworkSession()) {
                return false;
            }
            $id = self::id(session('userid'));

            return $id > 0 && self::gone($id);
        } catch (\Throwable $e) {
            self::reportFailure($e);

            return false;
        }
    }

    /**
     * A conta da sessão está na lixeira do Model? Usado com o arquivo de
     * conferência do app. Sem lixeira no Model não há leitura; com ela, serve a
     * linha que a conferência do login social já lê em todo pedido.
     */
    public static function inTrash(): bool
    {
        try {
            if (! session('logged') || ! self::isFrameworkSession() || self::trashColumn() === '') {
                return false;
            }
            $id  = self::id(session('userid'));
            $row = $id > 0 ? SocialAccountLink::sessionRow($id) : null;

            return $row !== null && self::trashed($row);
        } catch (\Throwable $e) {
            self::reportFailure($e);

            return false;
        }
    }

    /**
     * O mesmo, para a conta de quem abriu o "Entrar como". Fora dele não há
     * consulta. O horário de acesso não vale aqui, como no guard do app.
     *
     * Sessão sem a origem gravada só tem o login de quem entrou.
     */
    public static function impersonatorEnded(): bool
    {
        try {
            $login = (string) (session('impersonated_by') ?? '');
            if ($login === '' || ! session('logged') || ! self::isFrameworkSession()) {
                return false;
            }
            $origin = session('impersonation_origin');
            $id     = self::id(is_array($origin) ? ($origin['id'] ?? null) : null);

            return $id > 0 ? self::gone($id) : self::loginGone($login);
        } catch (\Throwable $e) {
            self::reportFailure($e);

            return false;
        }
    }

    /**
     * A linha da conta, lida uma vez por pedido. Gravar no cadastro neste pedido
     * esquece a lida. A falha também fica guardada: quem perguntar de novo no
     * mesmo pedido recebe a mesma exceção, sem outra consulta.
     *
     * @throws \Throwable a falha da leitura
     */
    public static function row(int $userId): ?object
    {
        $read = MadCache::once('session_account:' . $userId, static function () use ($userId): object {
            try {
                return (object) ['row' => DB::connection(self::CONN)->table(self::TABLE)->where('id', $userId)->first(), 'error' => null];
            } catch (\Throwable $e) {
                return (object) ['row' => null, 'error' => $e];
            }
        }, on: [self::TABLE]);

        if ($read->error !== null) {
            throw $read->error;
        }

        return $read->row === null ? null : clone $read->row;
    }

    /**
     * Anota que o cadastro não pôde ser lido e a sessão seguiu: só a classe e o
     * código do erro (a mensagem traz a consulta, com dado da pessoa). No máximo
     * um registro a cada dez minutos por app. Nunca lança.
     */
    public static function reportFailure(\Throwable $e): void
    {
        try {
            if (self::mayReport()) {
                Log::warning('[mad] A conferência do usuário da sessão não leu o cadastro; a sessão foi mantida.', [
                    'exception' => $e::class,
                    'code'      => (string) $e->getCode(),
                ]);
            }
        } catch (\Throwable) {
            // sem log: o pedido segue
        }
    }

    // ── interno ──────────────────────────────────────────────────────────

    /** Sem cadastro, com 'N' ou na lixeira. */
    private static function gone(int $userId): bool
    {
        $row = self::row($userId);

        return $row === null || self::off($row);
    }

    /** O mesmo, por login. O banco não garante login único: basta um ativo. */
    private static function loginGone(string $login): bool
    {
        return DB::connection(self::CONN)->table(self::TABLE)->where('login', $login)->get()
            ->every(static fn (object $row): bool => self::off($row));
    }

    private static function off(object $row): bool
    {
        return (string) ($row->active ?? '') === 'N' || self::trashed($row);
    }

    /** A linha é lida sem os filtros do Model: a coluna da lixeira, quando ele tem uma, se confere aqui. */
    private static function trashed(object $row): bool
    {
        $column = self::trashColumn();

        return $column !== '' && (string) ($row->{$column} ?? '') !== '';
    }

    /** A coluna da lixeira do Model de usuário; vazio quando ele não tem uma. */
    private static function trashColumn(): string
    {
        $user = new ('App\\Models\\Iam\\User')();

        return method_exists($user, 'getDeletedAtColumn') ? (string) $user->getDeletedAtColumn() : '';
    }

    /** `userid` do cadastro do framework é inteiro; outro formato é de outro cadastro. */
    private static function id(mixed $value): int
    {
        return is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : 0;
    }

    /** Sessão aberta pelo login do framework, sobre o cadastro de usuários dele? */
    private static function isFrameworkSession(): bool
    {
        if (! session()->exists('programs')) { // a presença: conta sem nenhum programa tem a lista vazia
            return false;
        }
        $guard    = (string) config('auth.defaults.guard');
        $provider = (string) config('auth.guards.' . $guard . '.provider');
        foreach (['App\\Models\\Iam\\User', ltrim((string) config('auth.providers.' . $provider . '.model'), '\\')] as $i => $class) {
            if ($i > 0 && $class === '') {
                continue; // provider sem Model: só o cadastro do template responde
            }
            if (! is_subclass_of($class, Model::class)) {
                return false;
            }
            $user = new $class();
            if ($user->getTable() !== self::TABLE || $user->getConnectionName() !== self::CONN || $user->getKeyName() !== 'id') {
                return false;
            }
        }

        return true;
    }

    /**
     * O carimbo fica em arquivo: com o cache no banco (o padrão do template), a
     * falha que se quer anotar é a mesma que impediria de carimbar.
     */
    private static function mayReport(): bool
    {
        try {
            return Cache::build(['driver' => 'file', 'path' => storage_path('framework/cache/data')])
                ->add(self::REPORT_KEY, 1, self::REPORT_EVERY);
        } catch (\Throwable) {
            return Cache::add(self::REPORT_KEY, 1, self::REPORT_EVERY);
        }
    }
}
