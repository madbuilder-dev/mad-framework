<?php

namespace Mad\Chart\Engine;

/**
 * Código JS dentro das opções do gráfico (formatador, função de cor…).
 *
 * Nas opções, o que é código é um objeto desta classe; todo o resto é texto e
 * sai no JSON como texto, seja qual for o conteúdo. O autor da tela continua
 * escrevendo `'::function (p) { … }::'` em `options()`: {@see fromAuthor()}.
 */
final class JsCode
{
    /** Chaves cujo valor é texto mostrado ou dado, nunca função. */
    private const TEXT_KEYS = ['name', 'text', 'subtext', 'value', 'id', 'link', 'sublink', 'description', 'seriesName', 'stack'];

    /** Listas de dados: os itens soltos delas são texto. */
    private const LIST_KEYS = ['data', 'source', 'dimensions', 'categories'];

    private function __construct(public readonly string $code)
    {
    }

    /** Código do próprio motor, como está escrito. */
    public static function raw(string $code): self
    {
        return new self($code);
    }

    /**
     * Opções do autor da tela: `'::código::'` vira código. Não vale para o que
     * só pode ser texto ou dado (nome, título, item de `data`), que segue texto.
     */
    public static function fromAuthor(array $options, string $key = ''): array
    {
        foreach ($options as $k => $v) {
            $own = is_string($k) ? $k : $key;
            if (is_array($v)) {
                $options[$k] = self::fromAuthor($v, $own);
            } elseif (is_string($v) && strlen($v) > 4 && str_starts_with($v, '::') && str_ends_with($v, '::')
                && !in_array($own, self::TEXT_KEYS, true)
                && (is_string($k) || !in_array($own, self::LIST_KEYS, true))) {
                // O corpo passa pelo JSON como sempre passou: quebra de linha e
                // aspas dentro de um texto do código continuam valendo.
                $body = substr((string) json_encode(substr($v, 2, -2), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 1, -1);
                $options[$k] = new self((string) preg_replace('~</(?=script)~i', '<\\/', $body));
            }
        }

        return $options;
    }

    /** Texto dentro de uma string JS entre aspas simples do código do motor. */
    public static function text(?string $value): string
    {
        $json = (string) json_encode((string) $value, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);

        return str_replace('\\/', '/', substr($json, 1, -1));
    }

    /** O mesmo, num trecho que o gráfico põe na página como HTML (a dica). */
    public static function html(?string $value): string
    {
        return self::text(htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    /** JSON de dado para dentro de um <script>. */
    public static function json(mixed $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    /** Opções com código → fonte JS para dentro de um <script>. */
    public static function encode(array $options): string
    {
        // Marca de uma vez só: nenhum texto gravado tem como repeti-la.
        $mark  = 'js-' . bin2hex(random_bytes(16)) . '-';
        $codes = [];
        array_walk_recursive($options, static function (&$v) use ($mark, &$codes) {
            if ($v instanceof self) {
                $token = $mark . count($codes);
                $codes['"' . $token . '"'] = $v->code;
                $v = $token;
            }
        });

        return strtr(self::json($options), $codes);
    }
}
