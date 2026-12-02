<?php

namespace Mad\Form;

/**
 * Fórum #468 — "Preencher valor quando" com um valor da SESSÃO do usuário
 * logado, a mesma lista do "Valor padrão > Sessão":
 *
 *   <mad-input-field name="revisado_por" label="Revisado por"
 *       fill-when="{situacao} == 'R'" fill-value="session('userid')" />
 *
 * Na TELA: o valor da sessão sai resolvido pelo servidor no atributo
 * `data-mad-fill-text` do campo, e o navegador o escreve como texto quando a
 * regra passa a valer (mad-ui.js, `_madFill`), igual a um texto fixo. Ele não
 * vira expressão: um nome com aspas ou chaves é só texto.
 *
 * No SALVAR o valor que o navegador mandou nesse campo não conta: com a regra
 * valendo, o servidor grava o valor da SESSÃO de quem salvou — ou mantém o
 * que o registro já tinha quando a tela abriu, quando ele voltou igual e o
 * preenchimento não o trocaria (sem `fill-overwrite`, ou a regra já valia ao
 * abrir). Qualquer outro valor (requisição adulterada com outro usuário) é
 * trocado pelo da sessão. Regra sem valer: o campo fica como veio.
 *
 * A regra de quem decide é {@see decide()}; o "como o registro estava ao
 * abrir" é do formulário (MadForm, pelo que o `fill($registro)` anotou no
 * estado cifrado da tela — nunca pelo navegador).
 */
final class SessionFill
{
    /** `session('chave')` — como o Studio escreve o "Valor padrão > Sessão". */
    private const RE = '/^\s*session\(\s*([\'"])([A-Za-z_][A-Za-z0-9_.]*)\1\s*\)\s*$/';

    /** A chave da sessão de um `fill-value`, ou null quando o valor não é `session('chave')`. */
    public static function key(string $expr): ?string
    {
        return preg_match(self::RE, $expr, $m) ? $m[2] : null;
    }

    /** O valor da sessão de quem está logado, como texto do campo ('' sem a chave). */
    public static function value(string $key): string
    {
        if ($key === '' || !function_exists('session')) {
            return '';
        }
        try {
            $v = session($key);
        } catch (\Throwable) {
            return '';
        }

        return self::text($v);
    }

    /** Texto do campo para um valor da sessão (lista de ids: separada por vírgula). */
    public static function text(mixed $v): string
    {
        if (is_bool($v)) {
            return $v ? '1' : '';
        }
        if (is_scalar($v)) {
            return (string) $v;
        }
        if (is_array($v)) {
            return implode(',', array_map('strval', array_filter($v, 'is_scalar')));
        }
        if ($v instanceof \Stringable) {
            return (string) $v;
        }

        return '';
    }

    /**
     * Atributo do campo com o valor que o navegador escreve.
     *
     * @internal chamado pelo Blade compilado (MadBlade::parseParams)
     */
    public static function attr(string $key): string
    {
        return 'data-mad-fill-text="' . htmlspecialchars(self::value($key), ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"';
    }

    /**
     * O valor que o Salvar grava no campo, ou null quando a regra não vale
     * (o campo fica como veio).
     *
     * @param array{fillWhen: string, fillSession: string, fillOverwrite?: bool} $formula
     * @param array<string, mixed> $values   os valores da tela (o que a regra lê)
     * @param bool                 $asOpened o valor enviado é o que o registro tinha ao abrir (e não era vazio)
     * @param bool                 $ruleAsOpened os campos que a regra lê voltaram como o registro estava ao abrir
     */
    public static function decide(array $formula, mixed $posted, array $values, bool $asOpened, bool $ruleAsOpened): ?string
    {
        if (WhenCondition::evaluate((string) ($formula['fillWhen'] ?? ''), $values) !== true) {
            return null;
        }
        // O que o registro já tinha e voltou igual: o navegador não o trocaria
        // (sem sobrescrever, ou a regra já valia ao abrir — não PASSOU a valer).
        if ($asOpened && (empty($formula['fillOverwrite']) || $ruleAsOpened)) {
            return is_scalar($posted) ? (string) $posted : '';
        }

        return self::value((string) ($formula['fillSession'] ?? ''));
    }

    /**
     * Os `{campo}` que a regra lê.
     *
     * @return list<string>
     */
    public static function ruleFields(string $when): array
    {
        preg_match_all('/\{([A-Za-z_][A-Za-z0-9_]*)\}/', $when, $m);

        return array_values(array_unique($m[1]));
    }
}
