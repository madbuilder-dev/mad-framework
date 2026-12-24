<?php
namespace Mad\Ui;
use Mad\Http\MadResponse;


/**
 * MadTransporter — Helper para controle de transporters via PHP.
 *
 * Inspirado no Star Trek: o transporter desmaterializa e rematerializa matéria.
 * Aqui, ele carrega e recarrega componentes via AJAX.
 *
 * Uso:
 *   return MadTransporter::energize('produtos');
 *   return MadTransporter::energize('produtos', ['status' => 1]);
 */
class MadTransporter
{
    /**
     * Header que o navegador manda quando a tela é pedida PARA DENTRO de um
     * <mad-transporter> (o GET do `Mad.get` e todo POST do wire de um
     * componente que mora nele). Valor = o `header` do transporter.
     */
    public const EMBED_HEADER = 'X-Mad-Embed';

    /**
     * Modos do `header` do <mad-transporter>. `row` é o do `<mad-row-expand>`
     * (tela aberta dentro da linha da listagem): `compact` sem o painel de
     * filtros. `body` (fw#633, aba do `<mad-dashboard-tabs embed="body">`): só
     * o conteúdo — sem cabeçalho, sem barra de ações, sem painel de filtros.
     */
    public const EMBED_MODES = ['compact', 'title', 'full', 'row', 'body'];

    /**
     * Recarrega um transporter por nome.
     * Retorna um MadResponse pronto para ser retornado de um action handler.
     */
    public static function energize(string $name, array $params = []): MadResponse
    {
        return (new MadResponse())->energize($name, $params);
    }

    /**
     * Como a tela deve desenhar o próprio cabeçalho, quando está embutida.
     *
     *   null      tela aberta sozinha (sem transporter) — cabeçalho normal;
     *   'compact' embutida: sem cartão de página, sem título/ícone/breadcrumb,
     *             só a barra de ações (o "Novo" da lista embutida) — padrão;
     *   'title'   embutida, com o título da tela em linha compacta;
     *   'full'    embutida, mas com o cabeçalho completo (como antes);
     *   'row'     aberta dentro da linha da listagem (`<mad-row-expand>`): igual
     *             a 'compact' e sem o bloco `<mad-*-filters>` — a linha já é o
     *             filtro. Ver {@see compactShell()} e {@see hidesFilters()};
     *   'body'    só o conteúdo (aba do `<mad-dashboard-tabs embed="body">`,
     *             cuja página de fora tem a barra de filtros): como 'row' e
     *             sem a barra de ações. Ver {@see hidesActions()}.
     *
     * Lido por page-container.blade.php e page-header.blade.php. O modo vem do
     * header da requisição, e não do estado do componente, para valer também
     * nos redesenhos (MadWire) da tela embutida: o mad-livewire.js repete o
     * header em todo POST de componente que está dentro de um transporter.
     */
    public static function embedHeader(): ?string
    {
        $raw = '';
        if (function_exists('request')) {
            try {
                $raw = (string) request()->header(self::EMBED_HEADER, '');
            } catch (\Throwable) {
                $raw = '';
            }
        }
        if ($raw === '') {
            $raw = (string) ($_SERVER['HTTP_X_MAD_EMBED'] ?? '');
        }
        $raw = strtolower(trim($raw));
        if ($raw === '') {
            return null;
        }

        return in_array($raw, self::EMBED_MODES, true) ? $raw : 'compact';
    }

    /**
     * A tela embutida desenha o casco enxuto (sem cartão de página, sem
     * título/breadcrumb, só a barra de ações)? `compact`, `title`, `row` e
     * `body` (este sem a barra de ações também).
     */
    public static function compactShell(?string $mode = null): bool
    {
        $mode ??= self::embedHeader();

        return in_array($mode, ['compact', 'title', 'row', 'body'], true);
    }

    /**
     * A barra de ações do cabeçalho (o "Novo" da lista) some? Só no modo
     * `body`: a aba mostra só o conteúdo da tela.
     */
    public static function hidesActions(?string $mode = null): bool
    {
        $mode ??= self::embedHeader();

        return $mode === 'body';
    }

    /**
     * O bloco `<mad-*-filters>` da tela some? Nos modos `row` e `body`: a tela
     * aberta na linha da listagem já chega filtrada pelo registro, e a aba do
     * `<mad-dashboard-tabs embed>` recebe os filtros da página de fora (que
     * tem a barra); uma segunda barra de filtros só ocupa espaço.
     */
    public static function hidesFilters(): bool
    {
        return in_array(self::embedHeader(), ['row', 'body'], true);
    }

    /**
     * `:params` do <mad-transporter> → array de parâmetros da tela embutida.
     *
     * Aceita array PHP (`:params="['pedido_id' => $id]"`), coleção/objeto e
     * string JSON (`:params="json_encode([...])"`, a forma histórica). Antes
     * só a string JSON era lida: um array PHP sumia calado e a tela embutida
     * abria sem o filtro — a lista mostrava os itens de TODOS os registros.
     *
     * Vazio devolve []. Valor presente mas ilegível devolve null: o blade
     * avisa (log + console) em vez de engolir.
     */
    public static function decodeParams(mixed $params): ?array
    {
        if ($params === null || $params === '' || $params === false) {
            return [];
        }
        if (is_array($params)) {
            return \Mad\Security\RecordOutput::plain($params);
        }
        if ($params instanceof \Illuminate\Contracts\Support\Arrayable) {
            return \Mad\Security\RecordOutput::toArray($params);
        }
        if ($params instanceof \JsonSerializable) {
            $v = $params->jsonSerialize();

            return is_array($v) ? $v : null;
        }
        if (is_object($params)) {
            return get_object_vars($params);
        }
        if (! is_string($params)) {
            return null;
        }
        $s = trim($params);
        if ($s === '') {
            return [];
        }
        $v = json_decode($s, true);

        return is_array($v) ? $v : null;
    }
}
