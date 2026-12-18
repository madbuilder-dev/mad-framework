<?php

namespace Mad\Help;

use Mad\Component\MadRenderContext;
use Mad\Site\MadDocMarkdown;

/**
 * "Dica ⓘ nos campos" do Manual do sistema (fórum #600, fase 2 do #227).
 *
 * Página do manual com a opção ligada (`dicas_nos_campos: true` no cabeçalho do
 * `.md`, que o MadBuilder grava) e vinculada a uma tela: cada campo da tela que
 * tem texto na página ganha o ⓘ ao lado do rótulo, o mesmo do `hint-icon`
 * ({@see \Mad\Support\FieldHint}). Campo com Dica própria fica com a dele.
 *
 * De onde sai o texto: a seção `## Campos` da página publicada, no formato que
 * o rascunho do Studio já gera, sem nada novo no Markdown:
 *
 *   | Nº | Campo | Obrigatório | O que preencher |
 *   |---|---|---|---|
 *   | 1 | Nome | Sim | Como aparece na nota fiscal. |
 *
 * A coluna "Campo" é o rótulo do campo na tela; o texto é a coluna "O que
 * preencher" (ou "Descrição"…; sem nenhuma delas, a última). Página escrita em
 * inglês ou espanhol vale também (`## Fields`, coluna "Field"/"Description").
 * Lista também vale:
 * `- **Nome:** Como aparece na nota fiscal.` A tabela sem coluna "Campo" (a
 * legenda `| Nº | O que é |` dos prints) não entra.
 *
 * O campo é achado pelo rótulo, sem diferença de maiúscula, acento, ":" e "*".
 * O texto padrão do rascunho ("Informe nome.") não vira dica: daria um ⓘ igual
 * em todo campo. O texto é Markdown de uma linha, renderizado com as regras do
 * manual (HTML cru vira texto, link inseguro sai).
 */
final class ManualFieldTips
{
    /** Teto do `.md` lido (a página publicada inteira). */
    private const MAX_PAGE_BYTES = 2 * 1024 * 1024;

    /** Título da seção (pt, en, es). */
    private const SECTION_HEADINGS = ['campos', 'fields'];

    /** Cabeçalho da coluna do rótulo (pt, en, es). */
    private const LABEL_HEADERS = ['campo', 'campos', 'rotulo', 'nome do campo', 'field', 'label', 'etiqueta', 'nombre del campo'];

    /** Cabeçalho da coluna do texto, na ordem de preferência (pt, en, es). */
    private const TEXT_HEADERS = [
        'o que preencher', 'como preencher', 'descricao', 'o que e', 'para que serve', 'dica', 'explicacao', 'observacao', 'observacoes',
        'what to fill in', 'how to fill in', 'description', 'what it is', 'tip',
        'que completar', 'como completar', 'que rellenar', 'que es', 'consejo',
    ];

    /** @var array<string, array<string, string>> rótulo dobrado → HTML, por pasta|versão|tela */
    private static array $cache = [];

    /** Limpa o cache (testes e depois de puxar o manual). */
    public static function flush(): void
    {
        self::$cache = [];
    }

    /**
     * Dica do manual para o campo com este rótulo, na tela que está sendo
     * desenhada. '' quando não há.
     */
    public static function forLabel(mixed $label): string
    {
        if (!is_scalar($label)) {
            return '';
        }
        $key = self::fold((string) $label);
        if ($key === '') {
            return '';
        }
        $component = MadRenderContext::getComponent();
        if ($component === null) {
            return '';
        }

        try {
            return self::forScreen(get_class($component))[$key] ?? '';
        } catch (\Throwable) {
            // Manual quebrado nunca derruba a tela: o campo só fica sem o ⓘ.
            return '';
        }
    }

    /**
     * Dicas da tela: rótulo dobrado ({@see fold()}) → HTML. A primeira página
     * (ordem do manual) que traz o campo vence.
     *
     * @return array<string, string>
     */
    public static function forScreen(string $class, ?ManualRepository $repo = null): array
    {
        $screen = ManualRepository::screenName($class);
        if ($screen === '') {
            return [];
        }
        $repo ??= new ManualRepository();
        $index = $repo->index();
        if ($index === null || $index['pages'] === []) {
            return [];
        }

        $key = $repo->root() . '|' . $index['manual_version'] . '|' . $index['generated_at'] . '|' . $screen;
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        $tips     = [];
        $markdown = null;
        foreach ($repo->pages() as $page) {
            if (!in_array($screen, $page['screens'], true)) {
                continue;
            }
            $file = $repo->markdownFile($page['path']);
            if ($file === null || (int) @filesize($file) > self::MAX_PAGE_BYTES) {
                continue;
            }
            [$front, $body] = MadDocMarkdown::splitFrontMatter((string) @file_get_contents($file));
            if (($front['dicas_nos_campos'] ?? false) !== true) {
                continue;
            }
            foreach (self::extract($body) as $label => $text) {
                if (isset($tips[$label])) {
                    continue;
                }
                $markdown ??= MadDocMarkdown::forManual(
                    $repo->root(),
                    ManualRepository::baseUrl() . '/prints',
                    \Mad\Routing\RoutingDriver::basePath()
                );
                $html = self::inlineHtml($markdown, $text);
                if ($html !== '') {
                    $tips[$label] = $html;
                }
            }
        }

        return self::$cache[$key] = $tips;
    }

    /**
     * Textos da seção "Campos" do Markdown: rótulo dobrado → texto (Markdown
     * de uma linha). Sem a seção, nada.
     *
     * @return array<string, string>
     */
    public static function extract(string $markdown): array
    {
        $lines   = preg_split('/\R/', $markdown) ?: [];
        $out     = [];
        $inFence = false;
        $level   = 0;    // nível do título "Campos" em que estamos (0 = fora)
        $count   = count($lines);

        for ($i = 0; $i < $count; $i++) {
            $line = $lines[$i];
            if (preg_match('/^\s{0,3}(```|~~~)/', $line)) {
                $inFence = !$inFence;
                continue;
            }
            if ($inFence) {
                continue;
            }
            if (preg_match('/^\s{0,3}(#{1,6})\s+(.+?)\s*#*\s*$/', $line, $h)) {
                $hLevel = strlen($h[1]);
                if ($level > 0 && $hLevel <= $level) {
                    $level = 0;
                }
                if ($level === 0 && self::isFieldsHeading($h[2])) {
                    $level = $hLevel;
                }
                continue;
            }
            if ($level === 0) {
                continue;
            }

            // Tabela: cabeçalho, linha de separação e as linhas de baixo.
            if (self::isTableRow($line) && isset($lines[$i + 1]) && self::isDelimiterRow($lines[$i + 1])) {
                $head = array_map([self::class, 'fold'], self::cells($line));
                $labelCol = self::column($head, self::LABEL_HEADERS);
                $textCol  = self::column($head, self::TEXT_HEADERS);
                if ($textCol === null) {
                    $textCol = count($head) - 1;
                }
                $i += 2;
                for (; $i < $count && self::isTableRow($lines[$i]); $i++) {
                    if ($labelCol === null || $textCol === $labelCol) {
                        continue;
                    }
                    $cells = self::cells($lines[$i]);
                    self::put($out, $cells[$labelCol] ?? '', $cells[$textCol] ?? '');
                }
                $i--;
                continue;
            }

            // Lista: "- **Nome:** texto", "- **Nome**: texto", "- **Nome** — texto".
            if (preg_match('/^\s{0,3}[-*+]\s+\*\*(.+?)\*\*\s*(?:[:\x{2014}\x{2013}-]\s*)?(.*)$/u', $line, $m)) {
                $label = rtrim(trim($m[1]), ':');
                self::put($out, $label, $m[2]);
            }
        }

        return $out;
    }

    /**
     * Rótulo comparável: sem Markdown, sem tag, sem acento, minúsculo, espaço
     * único, sem ":" e "*" das pontas.
     */
    public static function fold(string $label): string
    {
        $s = html_entity_decode(strip_tags($label), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = (string) preg_replace('/\\\\([\\\\`*_{}\[\]()#+\-.!|<>])/', '$1', $s);
        $s = str_replace(['**', '__', '`'], '', $s);
        $s = trim((string) preg_replace('/\s+/u', ' ', $s));
        $s = trim($s, " \t:*");
        if ($s === '') {
            return '';
        }
        if (class_exists(\Normalizer::class)) {
            $n = \Normalizer::normalize($s, \Normalizer::FORM_D);
            if (is_string($n)) {
                $s = (string) preg_replace('/\p{Mn}+/u', '', $n);
            }
        }

        return mb_strtolower($s, 'UTF-8');
    }

    // ── internos ────────────────────────────────────────────────────────────

    /** @param array<string, string> $out */
    private static function put(array &$out, string $label, string $text): void
    {
        $key  = self::fold($label);
        $text = trim($text);
        if ($key === '' || isset($out[$key]) || self::isFiller($key, $text)) {
            return;
        }
        $out[$key] = $text;
    }

    /** Vazio, travessão ou o texto padrão do rascunho ("Informe nome. Até 60 caracteres."). */
    private static function isFiller(string $label, string $text): bool
    {
        $t = self::fold($text);
        if ($t === '' || in_array($t, ['-', '—', '–', '.'], true)) {
            return true;
        }

        return (bool) preg_match('/^informe ' . preg_quote($label, '/') . '\.?(?: ate \d+ caracteres\.?)?$/u', $t);
    }

    private static function isFieldsHeading(string $text): bool
    {
        $t = self::fold($text);
        foreach (self::SECTION_HEADINGS as $h) {
            if ($t === $h || str_starts_with($t, $h . ' ')) {
                return true;
            }
        }

        return false;
    }

    private static function isTableRow(string $line): bool
    {
        $t = trim($line);

        return $t !== '' && str_contains($t, '|') && !preg_match('/^\s{0,3}(#|>)/', $line);
    }

    private static function isDelimiterRow(string $line): bool
    {
        return (bool) preg_match('/^\s*\|?\s*:?-{3,}:?\s*(\|\s*:?-{3,}:?\s*)*\|?\s*$/', $line);
    }

    /** @return list<string> células da linha da tabela (`\|` é barra de texto) */
    private static function cells(string $line): array
    {
        $t = trim($line);
        $t = (string) preg_replace('/^\|/', '', $t);
        $t = (string) preg_replace('/(?<!\\\\)\|$/', '', $t);
        $parts = preg_split('/(?<!\\\\)\|/', $t) ?: [];

        return array_map(static fn ($c) => str_replace('\\|', '|', trim($c)), $parts);
    }

    /**
     * @param list<string> $head   cabeçalhos dobrados
     * @param list<string> $names  nomes aceitos, na ordem de preferência
     */
    private static function column(array $head, array $names): ?int
    {
        foreach ($names as $name) {
            $i = array_search($name, $head, true);
            if ($i !== false) {
                return (int) $i;
            }
        }

        return null;
    }

    /** Markdown de uma linha → HTML sem o `<p>` de fora. */
    private static function inlineHtml(MadDocMarkdown $markdown, string $text): string
    {
        $html = trim((string) ($markdown->renderMarkdown($text)['html'] ?? ''));
        if (preg_match('#^<p>(.*)</p>$#s', $html, $m) && !str_contains($m[1], '<p>')) {
            $html = trim($m[1]);
        }

        return $html;
    }
}
