<?php

namespace Mad\Security;

use Mad\Database\DataScope;

/**
 * "Visível para" (fórum #346): `visible-groups` e `visible-users` na aba
 * (`<mad-tab-panel>`), na seção (`<mad-form-section>`, `<mad-card>`), na grade
 * (`<mad-grid>`, `<mad-field-list>`, `<mad-detail-form>`) e no campo.
 *
 * O MadBlade embrulha a tag num `if` que chama allows() a CADA requisição, para
 * o usuário logado — o compilado é o mesmo para todos, o resultado não. Negado,
 * o bloco não executa: nada dele vai no HTML nem no estado da tela, e os campos
 * dele ficam anotados como negados no formulário (MadForm::denyFields), que os
 * ignora no Salvar mesmo que o navegador mande.
 *
 * Regra (aprovada pelo MAD BOSS em 17/11/2026):
 *  - basta casar UM: o login está em `visible-users`, ou um dos grupos EFETIVOS
 *    do usuário (diretos + os dos papéis e da unidade, mesma regra das
 *    permissões — PermissionResolver) está em `visible-groups`;
 *  - grupo pelo CÓDIGO (o do Studio › Grupos de permissão); grupo sem código
 *    no Studio casa pelo NOME, que é o que o Studio grava dele ({@see byName()}:
 *    no app todo grupo tem código, criado do nome). Sem diferenciar maiúsculas;
 *  - o administrador dono (login `admin`, grupo 1 — OwnerAdmin) sempre vê;
 *  - sem sessão, ou grupo/login que não existe mais (renomeado, apagado):
 *    NEGA. Nada aqui lança nem escreve o nome do grupo/usuário em mensagem.
 *
 * É restrição de TELA, não permissão do dado: o mesmo dado pode aparecer numa
 * listagem, exportação ou na API — restrinja também lá.
 */
final class VisibleFor
{
    /** Lista do atributo ("rh, financeiro") → itens sem espaço nas pontas. */
    public static function parse(string $list): array
    {
        $out = [];
        foreach (preg_split('/[,;\n]+/', $list) ?: [] as $item) {
            $item = trim($item);
            if ($item !== '') {
                $out[] = $item;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * A regra `['g' => grupos, 'u' => logins]` de um atributo literal ("rh,
     * financeiro") ou de uma expressão (lista ou texto); null quando as duas
     * listas ficam vazias, isto é, sem restrição.
     *
     * @return array{g: list<string>, u: list<string>}|null
     */
    public static function rule(mixed $groups, mixed $users): ?array
    {
        $list = static function (mixed $v): array {
            if (is_string($v)) {
                return self::parse($v);
            }
            $out = [];
            foreach (is_array($v) ? $v : [] as $item) {
                if (is_scalar($item) && ($item = trim((string) $item)) !== '' && !in_array($item, $out, true)) {
                    $out[] = $item;
                }
            }

            return $out;
        };
        $g = $list($groups);
        $u = $list($users);

        return ($g === [] && $u === []) ? null : ['g' => $g, 'u' => $u];
    }

    /**
     * O usuário da sessão vê o bloco? Listas vazias = sem restrição (true).
     *
     * @param  list<string>|string  $groups
     * @param  list<string>|string  $users
     */
    public static function allows(array|string $groups, array|string $users): bool
    {
        $groups = is_array($groups) ? $groups : self::parse($groups);
        $users  = is_array($users) ? $users : self::parse($users);
        if ($groups === [] && $users === []) {
            return true;
        }

        $login = trim((string) self::session('login'));
        $uid   = (int) self::session('userid');
        if ($login === '' || $uid <= 0) {
            return false;
        }
        if (OwnerAdmin::session()) {
            return true;
        }

        return self::matches($groups, $users, $login, $uid);
    }

    /**
     * O usuário da sessão está nas listas? Login sem diferenciar maiúsculas, ou
     * um dos grupos EFETIVOS pelo código (ou pelo nome, ver {@see byName()}).
     * Mesma regra do "Visível para" e do "Somente leitura para"
     * ({@see ReadonlyFor}); quem chama decide sessão e administrador.
     *
     * @param  list<string>  $groups
     * @param  list<string>  $users
     *
     * @internal
     */
    public static function matches(array $groups, array $users, string $login, int $uid): bool
    {
        $me = mb_strtolower($login);
        foreach ($users as $u) {
            if (mb_strtolower(trim((string) $u)) === $me) {
                return true;
            }
        }

        if ($groups === []) {
            return false;
        }
        $mine = self::groupsOf($uid);
        foreach ($groups as $wanted) {
            $text   = trim((string) $wanted);
            $wanted = mb_strtolower($text);
            if ($wanted === '') {
                continue;
            }
            foreach ($mine as $g) {
                // Pelo código; grupo sem código (linha antiga) casa pelo nome, a
                // não ser que o texto seja o código de outro: o código vence.
                $hit = $g['code'] !== ''
                    ? mb_strtolower($g['code']) === $wanted
                    : mb_strtolower($g['name']) === $wanted && ! self::isCode($wanted);
                if ($hit || self::byName($text, $g)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Começo do uuid dos grupos que vêm do Studio ("MADB" em hex, gravado pelo seeder do projeto). */
    private const STUDIO_UUID = '4d414442-';

    /**
     * O texto é o NOME deste grupo, e o grupo tem código?
     *
     * O Studio grava o nome de grupo sem código. No app ele tem um — criado do
     * nome ao salvar, o de antes de ser renomeado, o do módulo de mesmo nome ou
     * um digitado na tela Grupos —, e só pelo código quem era do grupo não via o
     * bloco (fórum #472). O nome vale, menos quando pode ser de outra coisa:
     *  - texto que é o código de ALGUM grupo (também na lixeira) vale só como
     *    código: nome igual ao código de outro não passa;
     *  - texto com cara de código (só minúsculas, números, `-`, `_` e `.`) só
     *    casa o nome se o código do grupo for o que o app cria desse nome: um
     *    código que não existe mais não cai num grupo qualquer de mesmo nome;
     *  - dois grupos com o mesmo nome: só o do Studio; sem a marca dele, o mais
     *    antigo, que é o que o seeder do projeto adota.
     * Erro ao ler os grupos: nega.
     *
     * @param array{id: int, name: string, code: string} $group
     */
    private static function byName(string $text, array $group): bool
    {
        $wanted = mb_strtolower($text);
        if ($group['code'] === '' || mb_strtolower($group['name']) !== $wanted) {
            return false;
        }
        if (preg_match('/^[a-z0-9_.-]+$/', $text) === 1) {
            $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $wanted), '-');
            if ($slug === '' || preg_match('/^' . preg_quote($slug, '/') . '(-\d+)?$/', mb_strtolower($group['code'])) !== 1) {
                return false;
            }
        }

        if (self::isCode($wanted)) {
            return false;
        }
        $owners = DataScope::memo('visible-for.owners', 'all', static fn (): array => self::owners());

        return ($owners[$wanted] ?? 0) === $group['id'];
    }

    /** O texto (minúsculo) é o código de algum grupo, também na lixeira? Não deu para ler = sim (nega). */
    private static function isCode(string $wanted): bool
    {
        $codes = DataScope::memo('visible-for.codes', 'all', static function (): ?array {
            try {
                $group = new \App\Models\Iam\Group();
                // Banco antigo, sem a coluna: ninguém tem código.
                if (! \Illuminate\Support\Facades\Schema::connection($group->getConnectionName())->hasColumn($group->getTable(), 'code')) {
                    return [];
                }
                $out = [];
                foreach (\App\Models\Iam\Group::query()->withoutGlobalScopes()->pluck('code') as $code) {
                    $out[mb_strtolower(trim((string) $code))] = true;
                }

                return $out;
            } catch (\Throwable) {
                return null;
            }
        });

        return $codes === null || isset($codes[$wanted]);
    }

    /**
     * O grupo dono de cada nome (minúsculo). Não deu para ler = nenhum (nega).
     *
     * @return array<string, int>
     */
    private static function owners(): array
    {
        foreach ([['id', 'name', 'uuid'], ['id', 'name']] as $cols) {
            try {
                $owners = $studio = [];
                foreach (\App\Models\Iam\Group::query()->orderBy('id')->get($cols) as $g) {
                    $name = mb_strtolower(trim((string) ($g->name ?? '')));
                    $owners[$name] ??= (int) $g->id;
                    if (str_starts_with(strtolower((string) ($g->uuid ?? '')), self::STUDIO_UUID)) {
                        $studio[$name] ??= (int) $g->id;
                    }
                }

                return $studio + $owners;
            } catch (\Throwable) {
                // banco antigo sem a coluna `uuid`: tenta só id e nome
            }
        }

        return [];
    }

    /**
     * Todas as regras deixam? (`[['g' => [...], 'u' => [...]], ...]`, como o
     * formulário guarda). Lista que não é de regras = nega.
     */
    public static function allowsAll(mixed $rules): bool
    {
        if (!is_array($rules)) {
            return false;
        }
        foreach ($rules as $rule) {
            if (!is_array($rule) || !self::allows((array) ($rule['g'] ?? []), (array) ($rule['u'] ?? []))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Grupos efetivos do usuário (diretos da sessão + dos papéis e da unidade),
     * com nome e código. Memo por requisição.
     *
     * @return list<array{id: int, name: string, code: string}>
     */
    public static function groupsOf(int $uid): array
    {
        return DataScope::memo('visible-for.groups', (string) $uid, static function () use ($uid): array {
            $ids = array_map('intval', (array) (self::session('usergroupids') ?? []));
            foreach (self::resolvedGroupIds($uid) as $id) {
                $ids[] = $id;
            }
            $ids = array_values(array_unique(array_filter($ids, static fn (int $i): bool => $i > 0)));
            if ($ids === [] || ! class_exists(\App\Models\Iam\Group::class)) {
                return [];
            }

            $out = [];
            foreach ([['id', 'name', 'code'], ['id', 'name']] as $cols) {
                try {
                    foreach (\App\Models\Iam\Group::query()->whereIn('id', $ids)->get($cols) as $g) {
                        $out[] = ['id' => (int) $g->id, 'name' => trim((string) ($g->name ?? '')), 'code' => trim((string) ($g->code ?? ''))];
                    }

                    return $out;
                } catch (\Throwable) {
                    $out = []; // banco antigo sem a coluna `code`: tenta só id e nome
                }
            }

            return $out;
        });
    }

    /** Grupos dados por papel (global e da unidade ativa). Fail-closed: erro = só os diretos. */
    private static function resolvedGroupIds(int $uid): array
    {
        if (! class_exists(\App\Models\Iam\User::class) || ! class_exists(\App\Service\Iam\PermissionResolver::class)) {
            return [];
        }
        try {
            $user = \App\Models\Iam\User::find($uid);
            if ($user === null) {
                return [];
            }
            $unit = self::session('userunitid');
            $res  = \App\Service\Iam\PermissionResolver::resolve($user, $unit !== null && (int) $unit > 0 ? (int) $unit : null);

            return array_map('intval', (array) ($res['group_ids'] ?? []));
        } catch (\Throwable) {
            return [];
        }
    }

    /** @internal valor da sessão do usuário logado (null sem sessão) */
    public static function session(string $key): mixed
    {
        try {
            return (function_exists('session') && app()->bound('session')) ? session($key) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
