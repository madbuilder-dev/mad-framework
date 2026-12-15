<?php

namespace Mad\Security;

/**
 * Reação de tela × ação de negócio, decidido pelo BLADE da própria tela
 * (fórum #538).
 *
 * Todo método público `onAlgumaCoisa` da tela vira caixinha de permissão — e o
 * perfil restrito leva 403 quando ela não está marcada. Para um botão, é isso
 * mesmo. Para a reação a um campo alterado (`mad:change="onNomeChange"`, o On
 * Change do Studio), a um registro escolhido ou ao período trocado na agenda,
 * não: o perfil "só Visualizar" parava de filtrar e de preencher a tela. No
 * On Change vale também uma chamada com argumento entre aspas,
 * `mad:change="onFiltro('nome')"` (6ª rodada): o valor é uma chamada só.
 *
 * A regra é pelo que a tela LIGA, nunca pelo nome do método: um método é
 * reação quando TODA menção a ele no Blade da tela é o valor de um destes
 * atributos ({@see ATTRIBUTES}) e o PHP da tela não o cita em texto (um
 * `'onAprovar'` numa ação de linha montada no PHP, um botão escrito num
 * `{!! !!}`). Ligado também a botão, `mad:click`, ação de linha ou qualquer
 * outra coisa: continua permissão. Na dúvida (Blade que inclui outro arquivo,
 * tela sem Blade legível), nada vira reação — fica como sempre foi.
 *
 * O MadBuilder repete esta régua ao ler a página (RoleActionVocab): as duas
 * pontas têm que concordar.
 */
final class ReactionBindings
{
    /**
     * Atributo do Blade → o que ele reage. O valor é o nome do método.
     *
     * Filtro não tem atributo próprio: o campo do filtro reage por `mad:change`
     * e a barra de filtros, a paginação e a ordenação da listagem chamam
     * métodos do próprio framework, que já não são permissão.
     */
    public const ATTRIBUTES = [
        'mad:change'      => 'campo alterado (On Change), com ou sem modificador (mad:change.blur) e argumento (onFiltro(\'nome\'))',
        'data-mad-change' => 'campo alterado (forma compilada do mad:change)',
        'on-change'       => 'coluna alterada na lista de itens (<mad-field-list-column>)',
        'on-seek'         => 'registro escolhido no campo de busca (<mad-seek-field>)',
        'on-range-change' => 'período trocado na agenda: anterior/próximo (<mad-agenda>)',
    ];

    /** Blade que traz outro arquivo: sem ver o outro arquivo, nada é reação. */
    private const OPAQUE = '/@(?:include\w*|each|extends|component|livewire)\b/';

    /**
     * Os métodos de `$methods` que o Blade liga SÓ a reações.
     *
     * @param  string[]  $methods  candidatos (`onAlgumaCoisa`)
     * @param  string  $blade  fonte do Blade da tela
     * @param  string  $php  fonte PHP da tela (classe e traits) — citação em
     *                       texto tira o método da lista
     * @return string[] na ordem de `$methods`
     */
    public static function reactionOnly(array $methods, string $blade, string $php = ''): array
    {
        $blade = self::withoutBladeComments($blade);
        if (trim($blade) === '' || preg_match(self::OPAQUE, $blade) === 1) {
            return [];
        }

        $reacoes = self::reactionOffsets($blade);
        $textoPhp = self::phpStrings($php);

        $saida = [];
        foreach ($methods as $metodo) {
            $metodo = (string) $metodo;
            if (preg_match('/^on[A-Z]\w*$/', $metodo) !== 1 || !isset($reacoes[$metodo])) {
                continue;
            }

            $padrao = '/(?<![\w$])' . preg_quote($metodo, '/') . '(?!\w)/';
            preg_match_all($padrao, $blade, $achados, PREG_OFFSET_CAPTURE);
            $soReacao = true;
            foreach ($achados[0] as [, $offset]) {
                if (!isset($reacoes[$metodo][$offset])) {
                    $soReacao = false; // botão, ação de linha, chamada no Blade…
                    break;
                }
            }
            if (!$soReacao || preg_match($padrao, $textoPhp) === 1) {
                continue;
            }

            $saida[] = $metodo;
        }

        return $saida;
    }

    /** On Change: o valor pode trazer argumento entre aspas (`onFiltro('nome')`). */
    private const CHANGE_ATTRS = 'mad:change(?:\.[\w-]+)*|data-mad-change';

    /** Os outros atributos: `onX` ou `onX(...)` sem aspas, como sempre. */
    private const OTHER_ATTRS = 'on-change|on-seek|on-range-change';

    /**
     * Onde cada método aparece como valor de um atributo de reação.
     *
     * `:on-change="..."` (expressão PHP) não casa de propósito: o valor é
     * calculado, então a menção conta como "outra coisa".
     *
     * No On Change o valor é UMA chamada: `onX`, `onX()` ou `onX(arg, …)`, e
     * cada argumento é texto entre a aspa que não fecha o atributo (com `{{ }}`
     * dentro, se quiser) ou um valor nu sem aspas, parênteses nem `;`. Duas
     * chamadas, `;`, conta, chamada dentro do argumento ou outro `onY` no
     * valor: não casa, e o método continua ação.
     *
     * @return array<string, array<int, true>> método => [offset => true]
     */
    private static function reactionOffsets(string $blade): array
    {
        $saida = [];
        foreach (self::reactionPatterns() as $tipo => $padrao) {
            preg_match_all($padrao, $blade, $achados, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($achados as $achado) {
                [$metodo, $offset] = $achado['metodo'];
                if ($tipo !== 'outros'
                    && preg_match_all('/(?<![\w$])on[A-Z]\w*/', $achado[0][0]) !== 1) {
                    continue; // outro método no mesmo valor
                }
                $saida[$metodo][$offset] = true;
            }
        }

        return $saida;
    }

    /** @return array<string, string> */
    private static function reactionPatterns(): array
    {
        static $padroes = null;
        if ($padroes !== null) {
            return $padroes;
        }

        $antes = '/(?<![\w:.@-])';
        $echo = '\{\{(?:(?!\}\}).)*\}\}';                    // {{ … }} numa linha
        $echoNu = '\{\{(?:(?!\}\})[^"\'])*\}\}';             // idem, sem aspas
        $nu = '(?:' . $echoNu . '|[^"\'(),;{]|\{(?!\{))+';   // argumento sem aspas

        $padroes = [];
        foreach (['aspas-duplas' => ['"', "'"], 'aspas-simples' => ["'", '"']] as $tipo => [$fora, $dentro]) {
            $texto = $dentro . '(?:' . $echo . '|[^"\'\\\\{\n]|\{(?!\{))*' . $dentro;
            $arg = '(?:\s*' . $texto . '\s*|' . $nu . ')';
            $padroes[$tipo] = $antes . '(?:' . self::CHANGE_ATTRS . ')\s*=\s*' . $fora
                . '\s*(?<metodo>on[A-Z]\w*)\s*(?:\((?:' . $arg . '(?:,' . $arg . ')*)?\))?\s*' . $fora . '/';
        }
        $padroes['outros'] = $antes . '(?:' . self::OTHER_ATTRS . ')'
            . '\s*=\s*(["\'])\s*(?<metodo>on[A-Z]\w*)\s*(?:\([^"\']*\))?\s*\1/';

        return $padroes;
    }

    private static function withoutBladeComments(string $blade): string
    {
        return preg_replace('/\{\{--.*?--\}\}/s', '', $blade) ?? $blade;
    }

    /**
     * Só o TEXTO do PHP: strings e HTML solto. Comentários (os marcadores
     * `// @mad-block:change:onNomeChange {` do MadBuilder), a declaração do
     * método e as chamadas `$this->onX()` ficam de fora — não ligam nada.
     */
    private static function phpStrings(string $php): string
    {
        if (trim($php) === '') {
            return '';
        }
        if (!str_starts_with(ltrim($php), '<?php')) {
            $php = "<?php\n" . $php;
        }

        try {
            $tokens = token_get_all($php);
        } catch (\Throwable $e) {
            return $php; // fonte que não tokeniza: tudo conta como texto
        }

        $texto = '';
        foreach ($tokens as $token) {
            if (is_array($token)
                && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], true)) {
                $texto .= $token[1] . "\n";
            }
        }

        return $texto;
    }

    // ── Na tela do app ──────────────────────────────────────────────────────

    /** @var array<string, array{arquivos: string[], assinatura: string, metodos: array<string, true>}> */
    private static array $porClasse = [];

    /**
     * Os métodos da classe que o Blade dela liga só a reações, ou `[]` quando
     * não dá para saber (sem Blade literal, Blade que inclui outro arquivo).
     *
     * Releitura barata: a resposta fica guardada pela data dos arquivos (a
     * tela, os traits e o Blade), e uma edição pelo Teste Online a refaz.
     *
     * @return array<string, true>
     */
    public static function forClass(string $fqcn): array
    {
        try {
            $ref = new \ReflectionClass($fqcn);
        } catch (\Throwable $e) {
            return [];
        }

        // O gate pergunta a cada ação: só a data dos arquivos já lidos é
        // conferida; a leitura de verdade acontece quando um deles mudou.
        $memo = self::$porClasse[$ref->getName()] ?? null;
        if ($memo !== null && $memo['assinatura'] === self::signature($memo['arquivos'])) {
            return $memo['metodos'];
        }

        $trechos = self::phpPieces($ref);
        $blade = self::bladeFileOf($ref);
        $arquivos = array_values(array_unique(array_merge(
            $blade === null ? [] : [$blade],
            array_column($trechos, 'file')
        )));

        if ($blade === null) {
            self::$porClasse[$ref->getName()] = [
                'arquivos' => $arquivos, 'assinatura' => self::signature($arquivos), 'metodos' => [],
            ];

            return [];
        }

        $candidatos = [];
        foreach ($ref->getMethods(\ReflectionMethod::IS_PUBLIC) as $m) {
            if (!$m->isStatic() && preg_match('/^on[A-Z]/', $m->getName()) === 1) {
                $candidatos[] = $m->getName();
            }
        }

        $php = implode("\n", array_column($trechos, 'source'));
        $metodos = array_fill_keys(
            self::reactionOnly($candidatos, (string) @file_get_contents($blade), $php),
            true
        );

        self::$porClasse[$ref->getName()] = [
            'arquivos' => $arquivos, 'assinatura' => self::signature($arquivos), 'metodos' => $metodos,
        ];

        return $metodos;
    }

    /** @param string[] $arquivos */
    private static function signature(array $arquivos): string
    {
        $assinatura = '';
        foreach ($arquivos as $arquivo) {
            $assinatura .= $arquivo . '@' . (@filemtime($arquivo) ?: 0) . ';';
        }

        return $assinatura;
    }

    /** Esquece o que já foi lido (código ou Blade da tela mudou). */
    public static function flush(): void
    {
        self::$porClasse = [];
    }

    /**
     * O arquivo Blade da tela, quando o nome da view é LITERAL no `viewName()`
     * (telas do MadBuilder) ou no `view()` (telas escritas à mão) e existe.
     * Nome calculado, ou mais de uma view possível: null.
     */
    private static function bladeFileOf(\ReflectionClass $ref): ?string
    {
        if (!function_exists('view')) {
            return null;
        }

        foreach (['viewName', 'view'] as $nome) {
            if (!$ref->hasMethod($nome)) {
                continue;
            }
            $metodo = $ref->getMethod($nome);
            if (str_starts_with($metodo->getDeclaringClass()->getName(), 'Mad\\')) {
                continue;
            }

            $views = [];
            foreach (self::literals($metodo) as $literal) {
                try {
                    if (preg_match('/^[\w.\-\/:]+$/', $literal) === 1 && view()->exists($literal)) {
                        $views[$literal] = true;
                    }
                } catch (\Throwable $e) {
                    // nome que o finder recusa: não é view
                }
            }

            if (count($views) > 1) {
                return null; // a tela escolhe a view em tempo de execução
            }
            if (count($views) === 1) {
                try {
                    $arquivo = view()->getFinder()->find((string) array_key_first($views));
                } catch (\Throwable $e) {
                    return null;
                }

                return is_string($arquivo) && is_file($arquivo) ? $arquivo : null;
            }
        }

        return null;
    }

    /** @return string[] strings literais do corpo do método */
    private static function literals(\ReflectionMethod $metodo): array
    {
        $fonte = self::lines($metodo->getFileName(), $metodo->getStartLine(), $metodo->getEndLine());
        if ($fonte === '') {
            return [];
        }

        $saida = [];
        foreach (token_get_all("<?php\n" . $fonte) as $token) {
            if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING) {
                $saida[] = stripcslashes(substr($token[1], 1, -1));
            }
        }

        return $saida;
    }

    /**
     * O PHP da tela que pode ligar um método: o corpo da classe, das classes
     * da aplicação de que ela herda e dos traits que ela usa (fora `Mad\`).
     *
     * @return array<int, array{file: string, source: string}>
     */
    private static function phpPieces(\ReflectionClass $ref): array
    {
        $pecas = [];
        $vistos = [];
        $fila = [$ref];

        while ($fila !== []) {
            $atual = array_shift($fila);
            $nome = $atual->getName();
            if (isset($vistos[$nome]) || str_starts_with($nome, 'Mad\\') || $atual->isInternal()) {
                continue;
            }
            $vistos[$nome] = true;

            $arquivo = $atual->getFileName();
            if (is_string($arquivo) && $arquivo !== '') {
                $pecas[] = [
                    'file'   => $arquivo,
                    'source' => self::lines($arquivo, (int) $atual->getStartLine(), (int) $atual->getEndLine()),
                ];
            }

            foreach ($atual->getTraits() as $trait) {
                $fila[] = $trait;
            }
            if ($pai = $atual->getParentClass()) {
                $fila[] = $pai;
            }
        }

        return $pecas;
    }

    private static function lines(string|false $arquivo, int|false $de, int|false $ate): string
    {
        if (!is_string($arquivo) || !is_file($arquivo) || !$de || !$ate) {
            return '';
        }

        $linhas = @file($arquivo);
        if (!is_array($linhas)) {
            return '';
        }

        return implode('', array_slice($linhas, $de - 1, $ate - $de + 1));
    }
}
