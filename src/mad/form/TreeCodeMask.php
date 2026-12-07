<?php

namespace Mad\Form;

/**
 * Hierarquia por código no combo de banco (`code-column` + `code-mask`,
 * fórum #502): o plano de contas cujo código guarda o nível e o subnível na
 * mesma coluna — `1.00.000` › `1.01.000` › `1.01.001` — sem coluna pai.
 *
 * A máscara diz o tamanho de cada nível (`9.99.999`: três níveis de 1, 2 e 3
 * posições). O pai de um código é ele com o último nível preenchido zerado:
 * `1.01.001` → `1.01.000` → `1.00.000`. Código com só o 1º nível preenchido
 * é raiz. Código que não encaixa na máscara (outro tamanho, outro separador,
 * caractere que não é letra nem dígito) não tem pai nem filho: fica na raiz,
 * como no `parent-column` o item cujo pai não está na lista.
 *
 * Nada daqui vira SQL cru: a máscara só aceita `9` e os separadores `. - /`;
 * o código lido do banco só vira padrão de LIKE depois de conferido contra
 * ela (letras, dígitos e os separadores dela — nunca `%`, `_` ou `\`); e
 * todo padrão e todo trecho de código vão para o banco como parâmetro.
 */
final class TreeCodeMask
{
    /** Tamanho máximo da máscara (posições + separadores). */
    public const MAX_LENGTH = 40;

    /** Níveis no máximo. */
    public const MAX_LEVELS = 10;

    /**
     * @param list<array{start:int, width:int}> $segments posição (a partir de 0) e tamanho de cada nível
     */
    private function __construct(private string $mask, private array $segments)
    {
    }

    /**
     * Máscara aceita: grupos de `9` separados por `.`, `-` ou `/`, com dois
     * níveis ou mais (ex.: `9.99.999`, `99-999`). Qualquer outra coisa: null.
     */
    public static function parse(mixed $mask): ?self
    {
        if (!is_string($mask)) {
            return null;
        }
        $mask = trim($mask);
        if ($mask === '' || strlen($mask) > self::MAX_LENGTH || preg_match('/^9+(?:[.\-\/]9+)+$/', $mask) !== 1) {
            return null;
        }
        preg_match_all('/9+/', $mask, $m, PREG_OFFSET_CAPTURE);
        $segments = [];
        foreach ($m[0] as [$run, $offset]) {
            $segments[] = ['start' => (int) $offset, 'width' => strlen($run)];
        }
        if (count($segments) < 2 || count($segments) > self::MAX_LEVELS) {
            return null;
        }

        return new self($mask, $segments);
    }

    /** A máscara como foi aceita (vai no token e na anotação do Salvar). */
    public function mask(): string
    {
        return $this->mask;
    }

    /** Quantos níveis a máscara tem. */
    public function levels(): int
    {
        return count($this->segments);
    }

    /** O código encaixa na máscara: mesmo tamanho, separadores no lugar, letra ou dígito em cada posição. */
    public function fits(mixed $code): bool
    {
        if (!is_string($code) || strlen($code) !== strlen($this->mask)) {
            return false;
        }
        for ($i = 0, $n = strlen($code); $i < $n; $i++) {
            $m = $this->mask[$i];
            $c = $code[$i];
            if ($m === '9' ? !ctype_alnum($c) : $c !== $m) {
                return false;
            }
        }

        return true;
    }

    /**
     * Nível do código: o número (1 a N) do último nível preenchido — que não
     * é só zeros. 0 = código todo zerado; -1 = não encaixa na máscara.
     */
    public function level(mixed $code): int
    {
        if (!$this->fits($code)) {
            return -1;
        }
        for ($j = count($this->segments); $j >= 1; $j--) {
            $seg = $this->segments[$j - 1];
            if (trim(substr((string) $code, $seg['start'], $seg['width']), '0') !== '') {
                return $j;
            }
        }

        return 0;
    }

    /** Código do pai: o último nível preenchido zerado. Null: raiz (1º nível), todo zerado ou fora da máscara. */
    public function parent(mixed $code): ?string
    {
        $level = $this->level($code);
        if ($level < 2) {
            return null;
        }

        return substr((string) $code, 0, $this->segments[$level - 1]['start']) . $this->zeroTail($level);
    }

    /**
     * Os pais do código, do pai direto até o 1º nível (`1.01.001` →
     * `1.01.000`, `1.00.000`).
     *
     * @return list<string>
     */
    public function ancestors(mixed $code): array
    {
        $out = [];
        while (($code = $this->parent($code)) !== null) {
            $out[] = $code;
        }

        return $out;
    }

    /**
     * Padrões de LIKE dos filhos de `$code` — os códigos cujo pai é ele: para
     * cada nível abaixo do dele, o mesmo começo, `_` naquele nível e o resto
     * como está (zeros). O próprio `$code` também casa (o nível só com
     * zeros): quem consulta o exclui. Vazio: código do último nível, todo
     * zerado ou fora da máscara (não tem filho).
     *
     * @return list<string>
     */
    public function childPatterns(mixed $code): array
    {
        $level = $this->level($code);
        if ($level < 1 || $level >= count($this->segments)) {
            return [];
        }
        $code = (string) $code;
        $out  = [];
        for ($j = $level + 1, $n = count($this->segments); $j <= $n; $j++) {
            $seg   = $this->segments[$j - 1];
            $out[] = substr($code, 0, $seg['start']) . str_repeat('_', $seg['width']) . substr($code, $seg['start'] + $seg['width']);
        }

        return $out;
    }

    /**
     * Padrão de LIKE dos códigos de nível até `$j`: `_` nos níveis 1..j,
     * zeros depois (`$j` = 0: o código todo zerado). Um código é do nível
     * `j` quando casa com o padrão de `j` e não com o de `j - 1`.
     */
    public function levelPattern(int $j): string
    {
        $out = '';
        $seg = 0;
        for ($i = 0, $n = strlen($this->mask); $i < $n; $i++) {
            if ($this->mask[$i] !== '9') {
                $out .= $this->mask[$i];
                $seg++;
                continue;
            }
            $out .= $seg < $j ? '_' : '0';
        }

        return $out;
    }

    /** Onde começa o nível `$j` (quantos caracteres vêm antes dele). */
    public function levelStart(int $j): int
    {
        return $this->segments[$j - 1]['start'];
    }

    /** O fim do código a partir do nível `$j`, zerado (com os separadores): `00.000` no nível 2 de `9.99.999`. */
    public function zeroTail(int $j): string
    {
        return strtr(substr($this->mask, $this->segments[$j - 1]['start']), '9', '0');
    }
}
