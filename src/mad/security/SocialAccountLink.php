<?php

namespace Mad\Security;

use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ligação entre a conta do app e o login com Google ou Microsoft.
 *
 * Na primeira entrada pelo provedor, a conta que já tem senha pede essa senha
 * uma vez ({@see SocialAccountPage}). Aqui ficam o estado da conta e as
 * gravações; quem decide quando a página aparece é o
 * {@see \Mad\Http\Middleware\LinkSocialAccount}.
 *
 * Três colunas em `mad_iam_user` (conexão `iam`, uma só mesmo com um banco por
 * empresa):
 *
 *  - social_email_hash  resumo do e-mail ligado. E-mail trocado = outra conta
 *                       para o provedor, e a página volta.
 *  - social_cut         `codigo|hora|P`: a sessão guarda o código que valia
 *                       quando a pessoa entrou e só segue com o mesmo código.
 *                       O sorteio dispensa comparar relógios. `P` = há um corte
 *                       pedido, que acontece quando a senha nova for usada.
 *  - social_keys_at     quando a pessoa respondeu sobre as chaves da conta.
 *
 * A migration cria as colunas; o app que só atualizou o framework não a recebe,
 * e {@see ensureColumns()} as cria na volta do provedor. O login por senha não
 * cria colunas nem depende delas.
 *
 * As revogações são feitas aqui, e não pelos serviços de token do app: aqueles
 * registram a falha e seguem, e aqui a falha tem de desfazer tudo.
 */
final class SocialAccountLink
{
    public const EMAIL = 'social_email_hash';

    public const CUT = 'social_cut';

    public const KEYS_AT = 'social_keys_at';

    /** Mapa `id da conta => código` na sessão. */
    public const SESSION_CODES = 'mad_account_codes';

    /** Folga entre relógios de servidores ao comparar o corte com o início do pedido. */
    private const CLOCK_SLACK = 5.0;

    private const CONN = 'iam';

    private const TABLE = 'mad_iam_user';

    /** Tokens MCP que pertencem a uma sessão (não são integração). */
    private const SESSION_SLUGS = ['copilot', 'agent_console'];

    private const PENDING = 'P';

    // ── colunas ──────────────────────────────────────────────────────────

    /** As três colunas existem? Perguntado ao banco, nunca deduzido de um valor vazio. */
    public static function hasColumns(): bool
    {
        return Schema::connection(self::CONN)->hasColumns(self::TABLE, [self::EMAIL, self::CUT, self::KEYS_AT]);
    }

    /**
     * Cria as que faltam. Fora de transação: o MySQL confirmaria a que estivesse
     * aberta. Dois pedidos ao mesmo tempo: um cria, o outro recebe "já existe"
     * e a conferência do fim responde por ambos.
     */
    public static function ensureColumns(): bool
    {
        try {
            if (self::hasColumns()) {
                return true;
            }
            $schema = Schema::connection(self::CONN);
            foreach ([self::EMAIL => 64, self::CUT => 80, self::KEYS_AT => 30] as $column => $length) {
                if ($schema->hasColumn(self::TABLE, $column)) {
                    continue;
                }
                try {
                    $schema->table(self::TABLE, static function (Blueprint $table) use ($column, $length): void {
                        $table->string($column, $length)->nullable();
                    });
                } catch (\Throwable) {
                    // já criada por outro pedido, ou sem permissão: a conferência abaixo decide
                }
            }

            return self::hasColumns();
        } catch (\Throwable $e) {
            self::log('colunas', $e);

            return false;
        }
    }

    // ── estado da conta ──────────────────────────────────────────────────

    /**
     * A linha da conta como está no banco. App sem a tabela de usuários do
     * framework (ou sem a conexão dela) não tem o que conferir: null. Qualquer
     * outra falha do banco sobe.
     */
    public static function row(int $userId): ?object
    {
        if ($userId <= 0) {
            return null;
        }
        try {
            return self::db()->table(self::TABLE)->where('id', $userId)->first();
        } catch (\Throwable $e) {
            return self::withoutTable($e);
        }
    }

    /** Null quando o app não tem o cadastro do framework; outra falha do banco sobe. */
    private static function withoutTable(\Throwable $e): null
    {
        if (empty(config('database.connections.' . self::CONN)) || ! self::hasTable(self::TABLE)) {
            return null;
        }

        throw $e;
    }

    public static function emailHash(int $userId, ?string $email): string
    {
        return hash('sha256', $userId . '|' . mb_strtolower(trim((string) $email)));
    }

    /** A conta já está ligada a este e-mail (falta, no máximo, responder sobre as chaves)? */
    public static function linked(object $row): bool
    {
        $saved = (string) ($row->{self::EMAIL} ?? '');

        return $saved !== '' && hash_equals($saved, self::emailHash((int) $row->id, $row->email ?? null));
    }

    /** Ligada, com a pergunta sobre as chaves em aberto? */
    public static function keysPending(object $row): bool
    {
        return self::linked($row) && (string) ($row->{self::KEYS_AT} ?? '') === '';
    }

    /**
     * Convite que ninguém usou: a senha gravada é aleatória. Exige as duas
     * datas, porque um cadastro próprio do app pode gravar senha sem data.
     */
    public static function neverHadPassword(object $row): bool
    {
        return (string) ($row->invited_at ?? '') !== '' && (string) ($row->password_changed_at ?? '') === '';
    }

    /**
     * Senha confere? Pelo mesmo caminho do login: o serviço de autenticação
     * próprio do app (rede da empresa), quando há um, ou a senha gravada.
     * Formato antigo (MD5), que o login já recusa, também não serve aqui.
     */
    public static function passwordMatches(object $row, #[\SensitiveParameter] string $password): bool
    {
        if ($password === '') {
            return false;
        }
        $service = (string) (mad_app_config()['permission']['auth_service'] ?? '');
        if ($service !== '' && class_exists($service)) {
            try {
                $service::authenticate(self::signInIdentifier($row), $password);

                return true;
            } catch (\Throwable) {
                return false;
            }
        }
        $stored = (string) ($row->password ?? '');

        return $stored !== '' && password_verify($password, $stored);
    }

    /** O que a pessoa digita para entrar neste app (login ou e-mail). */
    private static function signInIdentifier(object $row): string
    {
        $class = 'App\\Models\\Iam\\User';
        if (class_exists($class) && method_exists($class, 'signInIdentifier')) {
            return (string) (new $class())->newFromBuilder((array) $row)->signInIdentifier();
        }

        return (string) ($row->login ?? '');
    }

    /** O código do corte em vigor; null = a conta nunca teve corte. */
    public static function code(?object $row): ?string
    {
        $code = explode('|', (string) ($row->{self::CUT} ?? ''))[0];

        return $code !== '' ? $code : null;
    }

    private static function cutPending(object $row): bool
    {
        return (explode('|', (string) ($row->{self::CUT} ?? ''))[2] ?? '') === self::PENDING;
    }

    // ── sessão ───────────────────────────────────────────────────────────

    /**
     * A conta entrou nesta sessão agora: guarda o código que vale. Se o corte
     * aconteceu depois do início do pedido, a credencial foi conferida antes
     * dele: fica sem o código, e o próximo pedido encerra a sessão.
     *
     * @return object|null a linha lida, para quem precisar dela em seguida
     */
    public static function stampSession(int $userId, float $startedAt): ?object
    {
        $codes = (array) session(self::SESSION_CODES, []);
        $row   = self::row($userId);
        if ($row === null || array_key_exists($userId, $codes)) {
            return $row;
        }
        $codes[$userId] = ! self::cutSince($row, $startedAt) ? self::code($row) : null;
        session([self::SESSION_CODES => $codes]);

        return $row;
    }

    /**
     * A sessão trocou de conta sem login: personificação, ou a volta dela. A
     * conta de quem personifica guarda o código que tinha (sem código, continua
     * sem); a personificada recebe o de agora a cada vez. Login feito com outra
     * conta aberta também passa por aqui, e segue a regra do {@see stampSession()}.
     */
    public static function switchedAccount(int $from, int $to, float $startedAt): void
    {
        $codes = (array) session(self::SESSION_CODES, []);
        if (! array_key_exists($from, $codes)) {
            $codes[$from] = null;
        }
        $impersonated = (string) (session('impersonated_by') ?? '') !== '';
        if ($impersonated || ! array_key_exists($to, $codes)) {
            $row        = self::row($to);
            $codes[$to] = $impersonated || $row === null || ! self::cutSince($row, $startedAt) ? self::code($row) : null;
        }
        session([self::SESSION_CODES => $codes]);
    }

    public static function cutSince(object $row, float $startedAt): bool
    {
        $at = (float) (explode('|', (string) ($row->{self::CUT} ?? ''))[1] ?? 0);

        return $at > 0 && $at >= $startedAt - self::CLOCK_SLACK;
    }

    /**
     * A sessão aberta perdeu a validade? Vale para a conta da sessão e, durante
     * a personificação, também para a de quem personifica.
     */
    public static function sessionEnded(): bool
    {
        if (! session('logged')) {
            return false;
        }
        $codes = (array) session(self::SESSION_CODES, []);
        $ids   = [(int) session('userid')];
        $service = 'App\\Service\\Iam\\ImpersonationService';
        if ((string) (session('impersonated_by') ?? '') !== '' && defined($service . '::ORIGIN')) {
            $origin = (int) (session(constant($service . '::ORIGIN'))['id'] ?? 0);
            // Personificação aberta antes de a sessão guardar códigos: sem o que comparar.
            if (array_key_exists($origin, $codes)) {
                $ids[] = $origin;
            }
        }

        foreach (array_unique($ids) as $id) {
            $code = $id > 0 ? self::code(self::sessionRow($id)) : null;
            if ($code !== null && ! hash_equals($code, (string) ($codes[$id] ?? ''))) {
                return true;
            }
        }

        return false;
    }

    /**
     * A linha que a conferência da sessão já leu neste pedido, sem outra consulta.
     *
     * @internal usado também pelo SessionAccount
     */
    public static function sessionRow(int $userId): ?object
    {
        $reader = 'App\\Service\\Iam\\CurrentUser';
        if ($userId === (int) session('userid') && class_exists($reader) && method_exists($reader, 'find')) {
            try {
                $user = $reader::find($userId);
            } catch (\Throwable) {
                $user = null; // a leitura direta, abaixo, decide
            }
            if ($user !== null) {
                return (object) $user->getAttributes();
            }
        }
        if ($userId <= 0) {
            return null;
        }

        // Sem o CurrentUser: a linha que o SessionAccount já leu.
        try {
            return SessionAccount::row($userId);
        } catch (\Throwable $e) {
            return self::withoutTable($e);
        }
    }

    // ── chaves da conta ──────────────────────────────────────────────────

    /**
     * Chaves da API e tokens MCP ativos que não são de sessão.
     *
     * @return list<array{type: string, id: int, name: string, prefix: string, created_at: string, last_used_at: string}>
     */
    public static function keys(int $userId): array
    {
        $now = date('Y-m-d H:i:s');
        $out = [];

        if (self::hasTable('mad_api_token')) {
            $query = self::db()->table('mad_api_token')->where('user_id', $userId)->where('active', '1');
            foreach ($query->orderBy('id')->get() as $t) {
                if ((string) ($t->kind ?? '') !== 'login' && ! self::expired($t, $now)) {
                    $out[] = self::keyRow('api', $t);
                }
            }
        }

        if (self::hasTable('mad_mcp_token')) {
            $query = self::db()->table('mad_mcp_token')->where('user_id', $userId)->where('active', '1');
            foreach ($query->orderBy('id')->get() as $t) {
                if (! in_array((string) ($t->app_slug ?? ''), self::SESSION_SLUGS, true) && ! self::expired($t, $now)) {
                    $out[] = self::keyRow('mcp', $t);
                }
            }
        }

        return $out;
    }

    /** Impressão da lista mostrada, para saber se ela mudou até a resposta. */
    public static function keysSignature(array $keys): string
    {
        return hash('sha256', implode(',', array_map(static fn (array $k): string => $k['type'] . $k['id'], $keys)));
    }

    private static function keyRow(string $type, object $t): array
    {
        return [
            'type'         => $type,
            'id'           => (int) $t->id,
            'name'         => (string) ($t->name ?? ''),
            'prefix'       => (string) ($t->token_prefix ?? ''),
            'created_at'   => (string) ($t->created_at ?? ''),
            'last_used_at' => (string) ($t->last_used_at ?? ''),
        ];
    }

    private static function expired(object $t, string $now): bool
    {
        $at = (string) ($t->expires_at ?? '');

        return $at !== '' && $at < $now;
    }

    // ── gravações ────────────────────────────────────────────────────────

    /**
     * Liga a conta ao e-mail, com a resposta sobre as chaves.
     *
     * @param string|null $shown  impressão da lista mostrada; null = nada foi mostrado
     * @return bool false = a lista mudou desde a pergunta (nada foi gravado)
     *
     * @throws \Throwable qualquer falha desfaz tudo
     */
    public static function confirm(int $userId, string $emailHash, ?string $shown = null, bool $removeKeys = false): bool
    {
        $columns = self::hasColumns();

        $done = self::db()->transaction(static function () use ($userId, $emailHash, $shown, $removeKeys, $columns): ?array {
            $row  = self::locked($userId, $emailHash);
            $keys = self::keys($userId);
            if (self::keysSignature($keys) !== ($shown ?? self::keysSignature([]))) {
                return null;
            }
            if ($removeKeys) {
                self::revokeKeys($keys);
            }
            if ($columns) {
                $set = [self::EMAIL => $emailHash, self::KEYS_AT => date('Y-m-d H:i:s')];
                if (self::cutPending($row)) {
                    $set[self::CUT] = self::newCut();
                }
                self::update($userId, $set);
            }

            return $keys;
        });

        if ($done === null) {
            return false;
        }
        self::audit($userId, ['social_link' => ''], ['social_link' => $done === [] ? 'linked' : ($removeKeys ? 'linked, keys removed: ' : 'linked, keys kept: ') . count($done)]);

        return true;
    }

    /** Convite nunca usado: liga direto e cancela os links em aberto. */
    public static function confirmInvited(int $userId, string $emailHash): void
    {
        self::db()->transaction(static function () use ($userId, $emailHash): void {
            self::locked($userId, $emailHash);
            self::revokeLinks($userId);
            self::update($userId, [self::EMAIL => $emailHash, self::KEYS_AT => date('Y-m-d H:i:s')]);
        });
        self::audit($userId, ['social_link' => ''], ['social_link' => 'linked, invite']);
    }

    /**
     * A pessoa escolheu seguir sem a senha: a senha, as sessões, os links e as
     * tentativas em aberto deixam de valer. As chaves ficam para a pergunta
     * seguinte. As colunas têm de existir.
     *
     * @throws \Throwable qualquer falha desfaz tudo
     */
    public static function resetAccess(int $userId, string $emailHash): void
    {
        if (! self::hasColumns()) {
            throw new \RuntimeException('social account columns missing');
        }

        // Fora da transação: o cálculo é lento e a linha da conta fica travada.
        $password = password_hash(bin2hex(random_bytes(18)), PASSWORD_BCRYPT);

        self::db()->transaction(static function () use ($userId, $emailHash, $password): void {
            $row = self::locked($userId, $emailHash);
            $now = date('Y-m-d H:i:s');

            self::revokeLinks($userId);
            self::revokeSessionTokens($userId, $now);

            $set = [
                'password'    => $password,
                self::CUT     => self::newCut(),
                self::EMAIL   => $emailHash,
                self::KEYS_AT => self::keys($userId) === [] ? $now : null,
            ];
            // Colunas da política de senha: sem senha própria, sem troca pendente.
            if (property_exists($row, 'password_changed_at')) {
                $set['password_changed_at'] = null;
            }
            if (property_exists($row, 'must_change_password')) {
                $set['must_change_password'] = 'N';
            }
            self::update($userId, $set);
        });
        self::audit($userId, ['password' => 'x', 'social_link' => ''], ['password' => 'y', 'social_link' => 'password removed by the owner']);
    }

    /** O corte acontece quando a pessoa voltar com a senha nova. */
    public static function requestCut(int $userId, string $emailHash): void
    {
        self::db()->transaction(static function () use ($userId, $emailHash): void {
            $row   = self::locked($userId, $emailHash);
            $parts = explode('|', (string) ($row->{self::CUT} ?? '')) + ['', '0'];
            self::update($userId, [self::CUT => $parts[0] . '|' . ($parts[1] ?: '0') . '|' . self::PENDING]);
        });
    }

    // ── interno ──────────────────────────────────────────────────────────

    /** A linha travada até o fim da transação, ainda com o e-mail que o provedor confirmou. */
    private static function locked(int $userId, string $emailHash): object
    {
        $row = self::db()->table(self::TABLE)->where('id', $userId)->lockForUpdate()->first();
        if ($row === null || ! hash_equals($emailHash, self::emailHash($userId, $row->email ?? null))) {
            throw new \RuntimeException('social account changed');
        }

        return $row;
    }

    private static function update(int $userId, array $set): void
    {
        self::db()->table(self::TABLE)->where('id', $userId)->update($set);
    }

    private static function newCut(): string
    {
        return bin2hex(random_bytes(16)) . '|' . sprintf('%.6F', microtime(true)) . '|';
    }

    /** @param list<array{type: string, id: int}> $keys */
    private static function revokeKeys(array $keys): void
    {
        $now = date('Y-m-d H:i:s');
        foreach (['api' => 'mad_api_token', 'mcp' => 'mad_mcp_token'] as $type => $table) {
            $ids = array_column(array_filter($keys, static fn (array $k): bool => $k['type'] === $type), 'id');
            if ($ids !== []) {
                self::db()->table($table)->whereIn('id', $ids)->update(['active' => '0', 'revoked_at' => $now]);
            }
        }
    }

    /** Tokens MCP de sessão e as sessões abertas pela API (acesso e renovação). */
    private static function revokeSessionTokens(int $userId, string $now): void
    {
        $db = self::db();
        if (self::hasTable('mad_mcp_token')) {
            $db->table('mad_mcp_token')->where('user_id', $userId)->where('active', '1')
                ->whereIn('app_slug', self::SESSION_SLUGS)->update(['active' => '0', 'revoked_at' => $now]);
        }
        if (! self::hasTable('mad_api_session')) {
            return;
        }
        $sessions = $db->table('mad_api_session')->where('user_id', $userId)->whereNull('revoked_at')->pluck('id')->all();
        if ($sessions === []) {
            return;
        }
        $db->table('mad_api_session')->whereIn('id', $sessions)->update(['revoked_at' => $now, 'revoked_reason' => 'password_changed']);
        $db->table('mad_api_token')->whereIn('session_id', $sessions)->where('active', '1')->update(['active' => '0', 'revoked_at' => $now]);
        if (self::hasTable('mad_api_refresh_token')) {
            $db->table('mad_api_refresh_token')->whereIn('session_id', $sessions)->whereNull('revoked_at')->update(['revoked_at' => $now]);
        }
    }

    /** Links de troca de senha e de convite. Ficam em arquivo: a sobra é conferida. */
    private static function revokeLinks(int $userId): void
    {
        $service = 'App\\Service\\Iam\\PasswordResetTokenService';
        if (! class_exists($service)) {
            return;
        }
        $service::revokeAllForUser($userId);

        $disk = \Mad\Service\MadScratchStorage::disk();
        foreach ($disk->files('password_resets') as $file) {
            $data = json_decode((string) $disk->get($file), true);
            if (is_array($data) && (int) ($data['user_id'] ?? 0) === $userId) {
                throw new \RuntimeException('password links still open');
            }
        }
    }

    /** Depois da transação: em SQLite o log divide o arquivo com a conta. */
    private static function audit(int $userId, array $old, array $new): void
    {
        try {
            $class = 'App\\Models\\Iam\\User';
            if (class_exists($class)) {
                $user = new $class();
                $user->setAttribute($user->getKeyName(), $userId);
                \Mad\Database\ChangeLog::record($user, $old, $new);
            }
        } catch (\Throwable $e) {
            self::log('registro', $e);
        }
    }

    private static function hasTable(string $table): bool
    {
        return Schema::connection(self::CONN)->hasTable($table);
    }

    private static function db(): Connection
    {
        return DB::connection(self::CONN);
    }

    public static function log(string $step, \Throwable $e): void
    {
        error_log('[SocialAccountLink] ' . $step . ': ' . \Mad\Ui\MadErrorRedactor::message($e));
    }
}
