<?php

namespace Mad\Database;

/**
 * TenantContext — F6 (modo POOL). Tenant atual p/ o row-scope.
 *
 * Fonte padrão: session('tenant_id') (populada no login por
 * ApplicationAuthenticationService::loadSessionVars). Override explícito p/ jobs/
 * console/testes via set(); p/ a API REST e o webhook por unidade via
 * setFromToken() (a empresa vem da credencial). null = sem tenant (scope não filtra).
 *
 * id() = tenant ATIVO (carimbo, MCP, PDV); readId() = o que a leitura filtra
 * (null na visão de todas as empresas do administrador — AdminScope).
 *
 * Pool ≠ bridge: aqui NÃO se repointa conexão (todos os tenants no MESMO DB); a
 * isolação é por LINHA (tenant_id) via trait BelongsToTenant, ligada pela flag
 * mad.tenant.row_scope_enabled.
 *
 * Namespace Mad\Database (não Mad\Tenant): mesmo prefixo PSR-4 de Transaction/
 * ConnectionRegistry — autoload portável (Linux case-sensitive) sem novo prefixo.
 *
 * name(): nome do tenant atual. A sessão só guarda o id (não existe
 * 'tenantname'), então é sempre uma leitura no model do esqueleto; sem
 * tenant_id na sessão deriva da unidade ativa (mesma regra do ChangeTenantForm).
 * Nunca lança: sem tenant, sem sessão ou sem DB devolve ''.
 *
 * COMO FIXAR: set() vale até o clear(). Quem chama devolve no fim, também com
 * erro: `TenantContext::set($id); try { … } finally { TenantContext::clear(); }`
 * ({@see UnitContext} tem o exemplo inteiro).
 */
class TenantContext
{
    private static ?int $override = null;
    private static bool $hasOverride = false;
    private static bool $byToken = false;

    public static function set(?int $id): void
    {
        self::$override = $id;
        self::$hasOverride = true;
        self::$byToken = false;
    }

    /**
     * Fixa o contexto a partir de uma credencial — token da API REST, chave do
     * webhook por unidade: a empresa é a da credencial, e o que se grava nela
     * é conferido como o que um usuário logado grava ({@see fromToken()}). O
     * set() de código (comando, fila, seed) não é conferido.
     */
    public static function setFromToken(?int $id): void
    {
        self::set($id);
        self::$byToken = true;
    }

    public static function clear(): void
    {
        self::$override = null;
        self::$hasOverride = false;
        self::$byToken = false;
    }

    public static function id(): ?int
    {
        if (self::$hasOverride) {
            return self::$override;
        }
        $sid = function_exists('session') ? session('tenant_id') : null;
        return ($sid === null || $sid === '') ? null : (int) $sid;
    }

    /**
     * Tenant que a LEITURA filtra agora — o do global scope `mad_tenant`. É o
     * id() de sempre, exceto na visão de todas as empresas do administrador do
     * dono ({@see AdminScope::readsAll()}): aí null (sem filtro). A gravação
     * (carimbo) e os caminhos estritos (MCP, PDV, filtros salvos) usam id().
     */
    public static function readId(): ?int
    {
        return AdminScope::readsAll() ? null : self::id();
    }

    /**
     * Sessão logada sem empresa, fora da visão do administrador e sem contexto
     * fixado por código — o caso em que o row-scope filtra só as linhas sem
     * empresa em vez de liberar todas (fw#501, fail-closed).
     */
    public static function loggedWithoutTenant(): bool
    {
        if (self::$hasOverride || self::id() !== null || AdminScope::readsAll()) {
            return false;
        }
        try {
            return function_exists('session') && (bool) session('logged');
        } catch (\Throwable) {
            return false;
        }
    }

    /** Contexto fixado por set() (job, console, API REST, teste)? */
    public static function overridden(): bool
    {
        return self::$hasOverride;
    }

    /** Contexto fixado por setFromToken() (API REST, webhook) — e não por código? */
    public static function fromToken(): bool
    {
        return self::$hasOverride && self::$byToken;
    }

    /** Nome do tenant atual; '' sem tenant, sem sessão ou sem DB (nunca lança). */
    public static function name(): string
    {
        if (!class_exists(\App\Models\Iam\Tenant::class)) {
            return '';
        }
        try {
            $id = self::id();
            // Sem tenant_id (app sem tenancy explícita, login por token): o
            // tenant é o da unidade ativa — mesma derivação do ChangeTenantForm.
            if ($id === null && !self::$hasOverride && class_exists(\App\Models\Iam\Unit::class)) {
                $unitId = UnitContext::id();
                $id = $unitId === null ? null : \App\Models\Iam\Unit::query()->withoutGlobalScope('mad_user_visibility')->find($unitId)?->tenant_id;
                $id = ($id === null || $id === '') ? null : (int) $id;
            }
            if ($id === null) {
                return '';
            }
            return trim((string) (\App\Models\Iam\Tenant::query()->withoutGlobalScope('mad_user_visibility')->find($id)?->name ?? ''));
        } catch (\Throwable) {
            return '';
        }
    }
}
