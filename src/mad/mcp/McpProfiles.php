<?php

namespace Mad\Mcp;

use Mad\Database\DataScope;

/**
 * McpProfiles — quais perfis da matriz do manifest valem para o usuário atual.
 *
 * A matriz (`permissions[<perfil>][<tool>]`) é montada no Studio (MCP ›
 * Permissões) sobre os `PermissionGroup` do projeto, e a chave é o id DA
 * PLATAFORMA. No app esses perfis viram `mad_iam_group` pelo NOME (o
 * `ProjectPermissionSeeder` faz `firstOrCreate(['name'])` e grava o `code`):
 * os ids não coincidem. Comparar o id da plataforma com o id do grupo do app
 * — o que o motor fazia — dava concessão ao grupo errado ou a nenhum.
 *
 * Com o bloco `profiles` no manifest ({@see McpManifest::profiles()}) o perfil
 * casa com o grupo do app pelo `code` quando os dois têm um, senão pelo nome
 * (sem diferenciar maiúsculas). Manifest SEM o bloco (escrito à mão, ou
 * publicado antes dele existir) segue comparando os ids crus, como sempre.
 *
 * Perfil de MÓDULO (`kind: module`, ou id `module:<id>` em manifest anterior
 * ao `kind`) casa pelo próprio módulo (fórum #594): o `code` dele é o
 * `mad_iam_module.code`, e vale quando o grupo desse módulo está entre os
 * grupos EFETIVOS da pessoa. O grupo do módulo nasce com o código gerado do
 * nome (`documentos-com-ia` para o módulo `documentos_ia`): código contra
 * código nunca casava, e quem dependia só desse grupo ficava sem tool. Sem
 * módulo com esse código no app (ou perfil sem código), o nome fica como
 * reserva. Grupo solto com o mesmo código do módulo não leva o perfil.
 *
 * Grupos do usuário = os EFETIVOS: diretos, dos papéis globais e dos papéis da
 * unidade ativa (licenciamento, respeitando os módulos contratados) — o mesmo
 * cálculo das telas ({@see \App\Service\Iam\PermissionResolver}). Vários
 * perfis somam; a negação de qualquer um vence (quem decide é o
 * {@see McpPermissionResolver}).
 *
 * Memo por requisição ({@see DataScope::memo()}, descartado entre requisições
 * no Octane): perfil trocado vale na próxima mensagem.
 */
final class McpProfiles
{
    /**
     * Ids de perfil (chaves de `permissions`) do usuário atual neste manifest.
     *
     * @return list<string>
     */
    public static function forManifest(McpManifest $manifest): array
    {
        $groups = self::appGroups();
        if ($groups === []) {
            return [];
        }

        if (! $manifest->hasProfiles()) {
            return array_values(array_unique(array_map(static fn (array $g): string => (string) $g['id'], $groups)));
        }

        $out = [];
        foreach ($manifest->profiles() as $profileId => $profile) {
            $hit = self::isModuleProfile((string) $profileId, $profile)
                ? self::matchesModule($profile, $groups)
                : self::matchesAny($profile, $groups);
            if ($hit) {
                $out[(string) $profileId] = true;
            }
        }

        return array_map('strval', array_keys($out));
    }

    /**
     * Perfil de módulo da matriz? `kind` publicado pelo Studio; sem ele
     * (manifest anterior), o id `module:<id>` do catálogo de perfis.
     *
     * @param array{name: string, code: string, kind?: string} $profile
     */
    public static function isModuleProfile(string $profileId, array $profile): bool
    {
        $kind = (string) ($profile['kind'] ?? '');
        if ($kind !== '') {
            return $kind === 'module';
        }

        return str_starts_with($profileId, 'module:');
    }

    /**
     * @param array{name: string, code: string}               $profile
     * @param list<array{id: int, name: string, code: string}> $groups
     */
    private static function matchesAny(array $profile, array $groups): bool
    {
        foreach ($groups as $g) {
            if (self::matches($profile, $g)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Perfil de módulo: o módulo do app com este código decide — o grupo dele
     * entre os grupos efetivos (que já respeitam o contrato da unidade ativa).
     * Sem esse módulo no app, ou perfil sem código: o nome (e o código, como
     * antes) contra os grupos efetivos.
     *
     * @param array{name: string, code: string}               $profile
     * @param list<array{id: int, name: string, code: string}> $groups
     */
    private static function matchesModule(array $profile, array $groups): bool
    {
        $effective = self::effectiveSet();
        if ($effective !== null) {
            $groups = array_values(array_filter($groups, static fn (array $g): bool => isset($effective[$g['id']])));
        }
        if ($groups === []) {
            return false;
        }

        if ($profile['code'] !== '') {
            $moduleGroups = self::moduleGroupIds($profile['code']);
            if ($moduleGroups !== []) {
                foreach ($groups as $g) {
                    if (isset($moduleGroups[$g['id']])) {
                        return true;
                    }
                }

                return false;
            }
        }

        foreach ($groups as $g) {
            if (self::matches($profile, $g) || self::sameName($profile, $g)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array{name: string, code: string}               $profile
     * @param array{id: int, name: string, code: string}      $group
     */
    private static function matches(array $profile, array $group): bool
    {
        if ($profile['code'] !== '' && $group['code'] !== '') {
            return strcasecmp($profile['code'], $group['code']) === 0;
        }

        return self::sameName($profile, $group);
    }

    /**
     * @param array{name: string}               $profile
     * @param array{name: string}               $group
     */
    private static function sameName(array $profile, array $group): bool
    {
        return $profile['name'] !== ''
            && mb_strtolower($profile['name']) === mb_strtolower(trim($group['name']));
    }

    /**
     * Grupos (id => true) dos módulos do app com este código. Vazio sem
     * módulo com o código, ou em app sem a tabela de módulos.
     *
     * @return array<int, true>
     */
    private static function moduleGroupIds(string $code): array
    {
        if (! class_exists(\App\Models\Iam\Module::class)) {
            return [];
        }

        try {
            $out = [];
            foreach (\App\Models\Iam\Module::catalog() as $module) {
                if ($module->group_id !== null && strcasecmp(trim((string) $module->code), $code) === 0) {
                    $out[(int) $module->group_id] = true;
                }
            }

            return $out;
        } catch (\Throwable) {
            // app anterior à tabela de módulos: fica a reserva pelo nome
            return [];
        }
    }

    /**
     * Grupos efetivos do usuário atual (id, nome, código).
     *
     * @return list<array{id: int, name: string, code: string}>
     */
    public static function appGroups(): array
    {
        $uid = McpCurrentUser::id();
        if ($uid === null || $uid <= 0) {
            return [];
        }

        return self::state($uid)['groups'];
    }

    /**
     * Grupos efetivos (id => true) do cálculo das telas, ou null quando o app
     * não tem o resolver (app antigo: valem os diretos do token).
     *
     * @return array<int, true>|null
     */
    private static function effectiveSet(): ?array
    {
        $uid = McpCurrentUser::id();
        if ($uid === null || $uid <= 0) {
            return [];
        }

        $ids = self::state($uid)['effective'];

        return $ids === null ? null : array_fill_keys($ids, true);
    }

    /**
     * @return array{groups: list<array{id: int, name: string, code: string}>, effective: list<int>|null}
     */
    private static function state(int $uid): array
    {
        return DataScope::memo('mcp.profiles.groups', (string) $uid, static function () use ($uid): array {
            $effective = self::effectiveGroupIds($uid);
            $ids       = array_map('intval', McpCurrentUser::groupIds());
            foreach ($effective ?? [] as $id) {
                $ids[] = $id;
            }
            $ids = array_values(array_unique(array_filter($ids, static fn (int $i): bool => $i > 0)));
            if ($ids === []) {
                return ['groups' => [], 'effective' => $effective];
            }

            $meta = self::groupMeta($ids);
            $out  = [];
            foreach ($ids as $id) {
                $out[] = ['id' => $id, 'name' => $meta[$id]['name'] ?? '', 'code' => $meta[$id]['code'] ?? ''];
            }

            return ['groups' => $out, 'effective' => $effective];
        });
    }

    /**
     * Grupos do cálculo das telas: diretos, dos papéis globais e dos papéis da
     * unidade ativa, só os dos módulos do contrato dela. Null sem o resolver
     * (app antigo). Com erro, nenhum: o perfil de módulo não libera nada às
     * cegas (os outros perfis seguem com os diretos do token).
     *
     * @return list<int>|null
     */
    private static function effectiveGroupIds(int $uid): ?array
    {
        if (! class_exists(\App\Models\Iam\User::class) || ! class_exists(\App\Service\Iam\PermissionResolver::class)) {
            return null;
        }

        try {
            $user = \App\Models\Iam\User::find($uid);
            if ($user === null) {
                return [];
            }
            $unit = self::session('userunitid');
            $res  = \App\Service\Iam\PermissionResolver::resolve($user, $unit !== null && (int) $unit > 0 ? (int) $unit : null);

            return array_values(array_map('intval', (array) ($res['group_ids'] ?? [])));
        } catch (\Throwable $e) {
            error_log('[mcp-profiles] grupos por papel indisponíveis: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * @param  list<int> $ids
     * @return array<int, array{name: string, code: string}>
     */
    private static function groupMeta(array $ids): array
    {
        if (! class_exists(\App\Models\Iam\Group::class)) {
            return [];
        }

        $out = [];
        foreach ([['id', 'name', 'code'], ['id', 'name']] as $cols) {
            try {
                foreach (\App\Models\Iam\Group::query()->whereIn('id', $ids)->get($cols) as $g) {
                    $out[(int) $g->id] = ['name' => (string) ($g->name ?? ''), 'code' => (string) ($g->code ?? '')];
                }

                return $out;
            } catch (\Throwable) {
                // app anterior à coluna `code`: tenta só com o nome
                $out = [];
            }
        }

        return $out;
    }

    private static function session(string $key): mixed
    {
        try {
            return (function_exists('session') && app()->bound('session')) ? session($key) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
