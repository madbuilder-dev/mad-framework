<?php
namespace Mad\Grid;
use Mad\Ui\MadAction;


/**
 * GridAction — Builder fluent de ações por linha para MadDataGrid.
 */
class GridAction
{
    public string  $method    = '';
    public string  $label     = '';
    public string  $icon      = '';
    public string  $confirm        = '';
    public string  $confirmPopover = '';
    public bool    $isDanger  = false;
    public bool    $isPrimary = false;
    public         $whenFn     = null;   // callable ($row) => bool
    /**
     * Segunda condição de exibir, somada à {@see $whenFn}: o `when-field` de
     * uma ação que também tem `display-condition` (as duas valem juntas).
     */
    public         $whenFieldFn = null;  // callable ($row) => bool
    public         $disabledFn = null;  // callable ($row) => bool
    /**
     * `deny-condition` (fw#636): callable ($row) => ?string. Texto = a ação
     * fica na linha, esmaecida e recusada, com o texto como dica; null/'' =
     * normal. Ver {@see denyReason()}.
     */
    public         $denyFn     = null;
    public         $transformFn = null; // callable ($row) => array de overrides
    public array   $params    = [];
    public string  $idField   = 'id';
    /** Dica do botão (o "Tooltip" do painel); vazio = o rótulo. */
    public string  $title     = '';
    /**
     * A dica com a formatação escrita na tag (`title="Ver <b>tudo</b>"`), já
     * limpa pelo compilador da grade. Vazio = a dica é texto.
     */
    public string  $tipHtml   = '';
    /** Cor livre do botão (o "Cor custom" do painel), no lugar da variante. */
    public string  $color     = '';
    /**
     * Variante do painel além de `danger`/`primary` (que têm flag própria):
     * uma de {@see VARIANTS}; '' = botão neutro.
     */
    public string  $variant   = '';

    /** Variantes que o botão da linha pinta além de danger e primary. */
    public const VARIANTS = ['success', 'warning', 'info', 'ghost'];

    // Navegação (nav action — sem AJAX no grid)
    public bool    $isNav      = false;
    public string  $navClass   = '';
    public string  $navMethod  = 'show';
    public bool    $navDrawer  = false;
    public bool    $navRow     = false; // abre o alvo anexado à linha (quick-edit)
    public array   $navParams  = [];   // ['param_name' => '{campo}' ou 'valor_fixo']
    /**
     * Chaves dos argumentos de `navigate="Tela::metodo({a}, {b})"`, na ordem
     * escrita: o 1º vai também para o 1º parâmetro do método (fórum #625).
     * Vazio quando a ação usa `params` (chaves nomeadas) ou não tem argumento.
     *
     * @var list<string>
     */
    public array   $navArgs    = [];
    public bool    $navView    = false; // ação Visualizar (fórum #351): abre com mad_view=1
    /** Opções do Mad.rowAttach (`expand`, `embed`, `label`) — ver MadAction::jsRowAttach(). */
    public array   $navRowOpts = [];
    /**
     * Params que a tela aberta repassa adiante (`_forward_param_*`): o "Novo"
     * da listagem filha do `<mad-row-expand forward-params>` já leva o filtro.
     */
    public array   $navForward = [];

    // Permissão por ação (tela de Perfis) — ver \Mad\Security\ActionGuard.
    /** Classe DONA da permissão: a tela do grid, ou o destino de uma navegação. */
    public string  $permClass  = '';
    /** Ação a perguntar ao perfil; vazio = o próprio $method. */
    public string  $permAction = '';
    /** Rótulo visível ao lado do ícone na linha — ver showLabel(). */
    public bool    $showLabel = false;

    public static function make(string $method): self
    {
        $a = new self();
        $a->method = $method;
        return $a;
    }

    public function label(string $label): self
    {
        $this->label   = $label;
        $this->tipHtml = $this->title === '' ? '' : $this->tipHtml;
        return $this;
    }

    public function icon(string $lucideIcon): self
    {
        $this->icon = $lucideIcon;
        return $this;
    }

    /**
     * Rótulo ao lado do ícone no botão da linha (<mad-act show-label>): a
     * ação principal fica legível sem passar o mouse. Sem ícone o rótulo já
     * aparece sozinho; no menu ⋮ e nos grupos ele sempre aparece.
     */
    public function showLabel(bool $on = true): self
    {
        $this->showLabel = $on;
        return $this;
    }

    public function confirm(string $message): self
    {
        $this->confirm = $message;
        return $this;
    }

    /**
     * Model da listagem (carimbado pelo MadDataGrid): com ele, a pergunta do
     * Excluir diz "e os arquivos dele" na linha que tem arquivo nas colunas
     * que o Model declara em `$madFiles` (fórum #274).
     */
    public ?string $filesModel = null;

    /** As ações que excluem o registro da linha: o Excluir embutido e o da listagem gerada. */
    private const DELETE_METHODS = ['onMadGridDelete', 'onDelete'];

    /**
     * A pergunta de confirmação desta ação para a linha: a de sempre, e no
     * Excluir de um registro com arquivo, com "e os arquivos dele".
     */
    public function confirmText(array $row): string
    {
        $message = $this->confirmPopover ?: $this->confirm;
        if ($message === '' || $this->filesModel === null || !in_array($this->method, self::DELETE_METHODS, true)) {
            return $message;
        }

        return \Mad\Database\MadRecordFiles::rowHasFiles($this->filesModel, $row)
            ? \Mad\Database\MadRecordFiles::withFilesNote($message)
            : $message;
    }

    /**
     * `success`, `warning`, `info` ou `ghost` — as variantes do painel da Ação
     * Grid além de `danger()`/`primary()`. Outro valor deixa o botão neutro.
     */
    public function variant(string $variant): self
    {
        $variant       = strtolower(trim($variant));
        $this->variant = in_array($variant, self::VARIANTS, true) ? $variant : '';
        return $this;
    }

    public function danger(): self
    {
        $this->isDanger = true;
        return $this;
    }

    public function primary(): self
    {
        $this->isPrimary = true;
        return $this;
    }

    /**
     * Callable, string 'Classe::metodo' ou só o nome do método da tela (ver
     * {@see resolveIn()}) que recebe a linha e retorna bool.
     */
    public function when($condition): self
    {
        $this->whenFn = $condition;
        return $this;
    }

    /** Condição por campo que vale junto com a do {@see when()}. */
    public function whenField(callable $condition): self
    {
        $this->whenFieldFn = $condition;
        return $this;
    }

    /**
     * "Visível para" da ação (fórum #526): `['g' => grupos, 'u' => logins]`,
     * ou null sem restrição. Ver {@see visibleFor()}.
     *
     * @var array{g: list<string>, u: list<string>}|null
     */
    public ?array $visibleFor = null;

    /**
     * Só estes grupos de permissão (pelo código) e logins recebem a ação — a
     * mesma regra do "Visível para" de aba, seção e grade
     * ({@see \Mad\Security\VisibleFor::allows()}). Para os outros ela some da
     * linha, no servidor, e a chamada é recusada (MadDataGrid e Detail Form).
     * Vale junto com o `display-condition`/`when-*`: as duas condições valem.
     * Listas vazias = sem restrição.
     *
     * @param  list<string>|string  $groups  "rh, financeiro" ou ['rh', 'financeiro']
     * @param  list<string>|string  $users
     */
    public function visibleFor(array|string $groups, array|string $users = []): self
    {
        $list = static function (array|string $v): array {
            if (is_string($v)) {
                return \Mad\Security\VisibleFor::parse($v);
            }
            $out = [];
            foreach ($v as $item) {
                if (is_scalar($item) && ($item = trim((string) $item)) !== '' && !in_array($item, $out, true)) {
                    $out[] = $item;
                }
            }

            return $out;
        };
        $g = $list($groups);
        $u = $list($users);
        $this->visibleFor = ($g === [] && $u === []) ? null : ['g' => $g, 'u' => $u];

        return $this;
    }

    /** O usuário logado recebe a ação? Sem "Visível para", sempre. */
    public function audienceAllows(): bool
    {
        return $this->visibleFor === null
            || \Mad\Security\VisibleFor::allows($this->visibleFor['g'], $this->visibleFor['u']);
    }

    /** A ação depende da linha para aparecer ou ficar habilitada? */
    public function hasRowConditions(): bool
    {
        return $this->whenFn !== null || $this->whenFieldFn !== null || $this->disabledFn !== null
            || $this->denyFn !== null;
    }

    /**
     * Recusa com motivo por linha (`deny-condition="Classe::metodo"`, fw#636):
     * callable, 'Classe::metodo' ou só o nome do método da tela, que recebe a
     * linha (como o `display-condition`) e devolve `?string`. Com texto, a
     * ação continua na linha, esmaecida e focável (`aria-disabled` +
     * `data-mad-deny`), com o texto como dica; o clique mostra a dica sem
     * executar, e o servidor recusa a chamada com o mesmo texto.
     */
    public function deny($condition): self
    {
        $this->denyFn = $condition;
        $this->denyMemo = null;
        return $this;
    }

    /** @var array{0: array, 1: string}|null a última linha avaliada e o motivo */
    private ?array $denyMemo = null;

    /**
     * O motivo da recusa da `deny-condition` nesta linha, ou '' (sem regra, ou
     * a regra devolveu null/vazio). Uma chamada por linha: o desenho pergunta
     * no estado, na dica e no desabilitado, e a regra roda uma vez só.
     */
    public function denyReason(array $row): string
    {
        if ($this->denyFn === null) {
            return '';
        }
        if ($this->denyMemo !== null && $this->denyMemo[0] === $row) {
            return $this->denyMemo[1];
        }
        $reason = '';
        if (is_callable($this->denyFn)) {
            $reason = self::denyText(self::_callRowCallback($this->denyFn, $row));
        } else {
            self::warnUncallable('deny-condition', $this->denyFn, $this->label ?: $this->method);
        }
        $this->denyMemo = [$row, $reason];

        return $reason;
    }

    /**
     * O que a `deny-condition` devolveu, como texto da dica: string (ou
     * Stringable) não vazia; qualquer outra coisa (null, '', bool) = sem
     * recusa.
     */
    public static function denyText(mixed $value): string
    {
        if ($value instanceof \Stringable) {
            $value = (string) $value;
        }

        return is_string($value) ? trim($value) : '';
    }

    /**
     * A dica da recusa desta ação na linha: a do perfil ("Sem permissão para
     * excluir"), senão o motivo da `deny-condition`; '' quando nenhuma recusa.
     */
    public function refusalTitle(array $row): string
    {
        return $this->denyTitle() ?: $this->denyReason($row);
    }

    /** Callable ou string 'Classe::metodo' que recebe (array $row) e retorna bool. */
    public function disabled($condition): self
    {
        $this->disabledFn = $condition;
        return $this;
    }

    /**
     * Define uma transformação dinâmica por linha.
     * O callable/string 'Classe::metodo' recebe (array $row) e retorna um array de overrides:
     *   ['label'=>'...', 'icon'=>'...', 'confirm'=>'...', 'danger'=>true, 'primary'=>false]
     * Campos omitidos mantêm o valor original da ação.
     */
    public function transform($fn): self
    {
        $this->transformFn = $fn;
        return $this;
    }

    /**
     * Resolve condição/transform escritos só com o NOME do método
     * (`display-condition="podeExcluir"`) contra as classes da tela.
     *
     * É assim que o painel Visibilidade do Studio grava a função: o método
     * nasce na própria tela, e o atributo leva só o nome. Um nome solto não é
     * chamável, e a condição era ignorada em silêncio — o botão aparecia em
     * toda linha mesmo com o método devolvendo false.
     *
     * Só toca string sem `::` que não seja função global; a primeira classe
     * que tiver o método `public static` vence.
     */
    public function resolveIn(string ...$hosts): self
    {
        $this->whenFn      = self::hostCallable($this->whenFn, $hosts);
        $this->disabledFn  = self::hostCallable($this->disabledFn, $hosts);
        $this->denyFn      = self::hostCallable($this->denyFn, $hosts);
        $this->transformFn = self::hostCallable($this->transformFn, $hosts);

        return $this;
    }

    /**
     * `'metodo'` → `'Classe::metodo'` quando alguma das classes tem o método
     * `public static`; qualquer outra coisa volta intacta.
     *
     * @param list<string> $hosts
     */
    public static function hostCallable(mixed $fn, array $hosts): mixed
    {
        if (!is_string($fn)) {
            return $fn;
        }
        $name = trim($fn);
        if ($name === '' || str_contains($name, '::') || is_callable($name)) {
            return $fn;
        }
        foreach ($hosts as $host) {
            $host = ltrim(trim((string) $host), '\\');
            if ($host !== '' && is_callable($host . '::' . $name)) {
                return $host . '::' . $name;
            }
        }

        return $fn;
    }

    /**
     * Retorna um clone da ação com as propriedades sobrescritas pelo transformFn.
     * Se não houver transformFn, retorna a própria instância sem clonar.
     *
     * Signature do callable (auto-detecta via reflection):
     *   - 1 arg: fn(array $row): array   — legado MAD (compat)
     *   - 2 args: fn(?object $object, array $row): array — compat legado
     */
    public function getTransformed(array $row): self
    {
        if ($this->transformFn === null || !is_callable($this->transformFn)) {
            return $this;
        }
        $override = (array) self::_callRowCallback($this->transformFn, $row);
        if (empty($override)) {
            return $this;
        }
        $clone = clone $this;
        if (array_key_exists('label',   $override)) $clone->label((string)$override['label']);
        if (array_key_exists('icon',    $override)) $clone->icon     = (string)$override['icon'];
        if (array_key_exists('confirm', $override)) $clone->confirm  = (string)$override['confirm'];
        if (array_key_exists('title',   $override)) $clone->title((string)$override['title']);
        if (array_key_exists('danger',  $override)) $clone->isDanger  = (bool)$override['danger'];
        if (array_key_exists('primary', $override)) $clone->isPrimary = (bool)$override['primary'];
        if (array_key_exists('variant', $override)) $clone->variant((string)$override['variant']);
        return $clone;
    }

    public function params(array $extra): self
    {
        $this->params = $extra;
        return $this;
    }

    /**
     * Os parâmetros extras PARA UMA LINHA, com as chaves com que foram
     * declarados: `{campo}` vira o valor da coluna naquela linha; o resto vai
     * como está. É o que segue para o método depois do id —
     * `metodo($id, array $extras)`. Campo que a linha não tem fica como foi
     * escrito.
     *
     * As chaves do painel (`params="{origem: lista, cliente: {cliente}}"`)
     * chegam ao método: `$extras['cliente']`. Antes chegava uma lista na ordem
     * declarada, e o método tinha de saber a posição de cada valor. Lista
     * escrita em código (`->params(['a', 'b'])`) continua lista.
     *
     * @return array<int|string, mixed>
     */
    public function rowParams(array $row): array
    {
        $out = [];
        foreach ($this->params as $key => $val) {
            if (is_string($val) && str_contains($val, '{')) {
                $val = preg_replace_callback(
                    '/\{(\w+)\}/',
                    fn ($m) => array_key_exists($m[1], $row) && (is_scalar($row[$m[1]]) || $row[$m[1]] === null)
                        ? (string) $row[$m[1]]
                        : $m[0],
                    $val
                );
            }
            $out[$key] = $val;
        }

        return $out;
    }

    /** Dica do botão quando o rótulo não basta (painel: Tooltip). */
    public function title(string $title): self
    {
        $this->title   = $title;
        $this->tipHtml = '';
        return $this;
    }

    /**
     * Cor livre do botão, no lugar da variante. Só o que é uma cor de CSS
     * (hex, nome, rgb()/hsl(), var(--x)) — o valor vai para um `style`.
     */
    public function color(string $color): self
    {
        $color = trim($color);
        $this->color = preg_match(
            '/^(?:#[0-9a-fA-F]{3,8}|[a-zA-Z]{3,24}|(?:rgb|hsl)a?\([0-9.,%\s\/]+\)|var\(--[\w-]+\))$/',
            $color
        ) ? $color : '';
        return $this;
    }

    /**
     * O `title` do botão da linha: o motivo da recusa do perfil, senão o da
     * `deny-condition` na linha (quando ela vem), senão a dica declarada,
     * senão o rótulo (o histórico).
     */
    public function tooltip(?array $row = null): string
    {
        return $this->denyTitle()
            ?: ($row !== null ? $this->denyReason($row) : '')
            ?: ($this->tipHtml !== '' ? \Mad\Support\MadTip::plain($this->tipHtml)
                : ($this->title !== '' ? $this->title : $this->label));
    }

    /** A dica formatada, para pôr ao lado do `title`. O motivo da recusa é sempre texto. */
    public function tipAttr(?array $row = null): string
    {
        return $this->tipHtml === '' || $this->denyTitle() !== '' || ($row !== null && $this->denyReason($row) !== '')
            ? '' : \Mad\Support\MadTip::attr($this->tipHtml);
    }

    public function idField(string $field): self
    {
        $this->idField = $field;
        return $this;
    }

    /**
     * Marca a ação como navegação — clique abre uma página/drawer sem AJAX no grid.
     *
     * @param string $targetClass  Classe destino (ex: 'PessoaForm')
     * @param string $targetMethod Método destino (padrão: 'show')
     * @param bool   $drawer       true → abre como drawer/modal (@madGet)
     */
    public function nav(string $targetClass, string $targetMethod = 'show', bool $drawer = false): self
    {
        $this->isNav     = true;
        $this->navClass  = $targetClass;
        $this->navMethod = $targetMethod;
        $this->navDrawer = $drawer;
        return $this;
    }

    /**
     * Abre o alvo ANEXADO à linha da grid (quick-edit inline).
     * Em card-view (sem <tr>) o client cai no comportamento overlay padrão.
     */
    public function row(bool $on = true, array $opts = []): self
    {
        $this->navRow     = $on;
        $this->navRowOpts = $opts;
        return $this;
    }

    /**
     * Chaves dos params (as do `:params`) que a tela aberta repassa como
     * `_forward_param_*` — o mesmo `forward-params` do `<mad-transporter>`.
     *
     * @param list<string> $keys
     */
    public function forward(array $keys): self
    {
        $this->navForward = array_values(array_filter(array_map(
            fn ($k) => trim((string) $k),
            $keys
        ), fn ($k) => $k !== ''));
        return $this;
    }

    /**
     * Gera os atributos HTML do botão para ações de navegação.
     *
     * Auto-detecta o wrapper da classe alvo:
     *   DRAWER/MODAL → Mad.overlay() (abre por cima)
     *   INTERNAL     → Mad.load()   (navega)
     *
     * O atributo `drawer` no template força overlay independente do wrapper.
     *
     * @param  mixed  $id  Valor do ID da linha
     * @return string      String de atributos HTML (safe para usar com {!! !!})
     */
    public function getNavAttr(mixed $id, array $row = []): string
    {
        $action = MadAction::to($this->navClass, $this->navMethod, $this->navRequest($id, $row));

        // navRow → tela anexada à linha (quick-edit, ou o <mad-row-expand>)
        if ($this->navRow) {
            return $action->onRowAttach($this->navRowOpts);
        }

        // navDrawer forçado → sempre overlay
        if ($this->navDrawer) {
            return $action->onget();
        }

        // Auto-detect via MadAction (le wrapper da classe destino)
        return $action->auto();
    }

    /**
     * Os parâmetros com que a tela de destino abre para esta linha: `{campo}`
     * vira o valor do registro.
     *
     * @return array<string, mixed>
     */
    public function navRequest(mixed $id, array $row = []): array
    {
        // Resolve parâmetros: {campo} → valor do registro
        if (!empty($this->navParams)) {
            $params = [];
            foreach ($this->navParams as $key => $val) {
                // `{id}` numa tabela cuja PK tem nome proprio (`codigo`,
                // `matricula`): a linha nao tem coluna `id`, mas o grid ja
                // resolveu o id da linha. Sem isto o navigate saia vazio e
                // o botao Editar abria o formulario em branco.
                $params[$key] = is_array($val)
                    ? array_map(static fn ($v) => \Mad\Ui\NavColumn::fill((string) $v, $row, $id), $val)
                    : \Mad\Ui\NavColumn::fill((string) $val, $row, $id);
            }
        } else {
            $params = ['id' => (string)$id];
        }

        $params = $this->bindNavArgs($params);

        // Ação Visualizar (`<mad-grid view-action>`): a tela abre só para leitura.
        if ($this->navView) {
            $params[\Mad\Form\ViewOnly::PARAM] = '1';
        }

        foreach ($this->navForward as $key) {
            if (array_key_exists($key, $params)) {
                $params['_forward_param_' . $key] = $params[$key];
            }
        }

        return $params;
    }

    /**
     * Quantidade de registros da tela de dentro, por linha (`show-count` do
     * <mad-row-expand>). null = a opção está desligada; linha ausente = o
     * número não pôde ser garantido e não aparece.
     *
     * @var array<string, int>|null
     */
    public ?array $rowCounts = null;

    /** A quantidade desta linha; null = não mostrar número. */
    public function rowCount(mixed $rowId): ?int
    {
        return is_scalar($rowId) ? ($this->rowCounts[(string) $rowId] ?? null) : null;
    }

    /** @var array<string, list<array{0: string, 1: bool}>|null> Parâmetros do método de destino, por "Classe::metodo". */
    private static array $navSignatures = [];

    /**
     * `navigate="Tela::onEdit({cliente_id})"` é uma chamada: o 1º argumento vai
     * para o 1º parâmetro do método (fórum #625).
     *
     * O argumento seguia com o nome da coluna (`cliente_id=3`) e o
     * `onEdit(int|string $id)` não recebia o id: erro 500 ao abrir, de
     * `Argumentos › Coluna` ou do modo Manual. Agora o valor vai também com o
     * nome do parâmetro (`id=3`). É o mesmo valor da linha que a ação já
     * mandava, e quem abre a URL já podia digitar `?id=`: o método de destino
     * segue conferindo permissão e trava como sempre.
     *
     * Nada muda quando:
     *   - o método tem um parâmetro com o nome da coluna (casa pelo nome, como antes);
     *   - o parâmetro já vai no pedido (`onEdit({id})`, ou `params` com a chave);
     *   - o parâmetro recebe o pedido inteiro (`onEdit(array $param)`, MadRequest,
     *     sem tipo chamado `$param`): ele já lê `$param['cliente_id']`;
     *   - a tela de destino não existe ou não tem o método.
     *
     * @param  array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function bindNavArgs(array $params): array
    {
        return self::bindCallArgs($this->navClass, $this->navMethod ?: 'show', $this->navArgs, $params);
    }

    /**
     * A regra do {@see bindNavArgs()} para quem não é uma ação da listagem: o
     * botão do formulário com `navigate="Tela::onEdit({cliente_id})"` manda o
     * valor do registro aberto pelo mesmo caminho (fórum #625 r7,
     * MadBlade::navInline()).
     *
     * @param  list<string>         $navArgs nome de cada argumento, na ordem da chamada
     * @param  array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function bindCallArgs(string $navClass, string $navMethod, array $navArgs, array $params): array
    {
        if ($navArgs === [] || $navClass === '') {
            return $params;
        }

        $sig = self::navSignature($navClass, $navMethod);
        if ($sig === null) {
            return $params;
        }
        $names = array_column($sig, 0);

        foreach ($navArgs as $i => $key) {
            if (!isset($sig[$i]) || !array_key_exists($key, $params)) {
                continue;
            }
            [$name, $takesValue] = $sig[$i];
            if ($name === $key || !$takesValue || array_key_exists($name, $params)
                || in_array($key, $names, true)) {
                continue;
            }
            $params[$name] = $params[$key];
        }

        return $params;
    }

    /** @return list<array{0: string, 1: bool}>|null [nome, espera um valor] de cada parâmetro; null = sem método. */
    public static function navSignature(string $class, string $method): ?array
    {
        $k = $class . '::' . $method;
        if (array_key_exists($k, self::$navSignatures)) {
            return self::$navSignatures[$k];
        }

        $sig = null;
        if (class_exists($class) && method_exists($class, $method)) {
            $sig = [];
            foreach ((new \ReflectionMethod($class, $method))->getParameters() as $p) {
                $sig[] = [$p->getName(), \Mad\Component\MadComponent::_takesScalar($p)];
            }
        }

        return self::$navSignatures[$k] = $sig;
    }

    /**
     * Declara a quem perguntar pela permissão desta ação.
     *
     * A ação de uma linha pertence à TELA que contém o grid (é ela que o perfil
     * marca: "Pedidos", não "MadGrid"), exceto quando a ação NAVEGA — aí quem
     * manda é a tela de destino, que é a que vai abrir.
     *
     * @param string $class  Classe dona (vazio = ação fora do alcance do perfil).
     * @param string $action Ação a perguntar; vazio = o próprio método.
     */
    public function perm(string $class, string $action = ''): self
    {
        $this->permClass  = trim($class);
        $this->permAction = trim($action);
        return $this;
    }

    /**
     * O que o perfil diz sobre esta ação: allow | hide | disable.
     *
     * @return array{mode: 'allow'|'hide'|'disable', key: string|null, title: string}
     */
    private function permDecision(): array
    {
        // "Visível para" (fórum #526): quem não está na lista não recebe a
        // ação — some em qualquer modo do perfil, como o bloco restrito.
        if (!$this->audienceAllows()) {
            return ['mode' => 'hide', 'key' => null, 'title' => ''];
        }

        $acao = $this->permAction !== '' ? $this->permAction : $this->method;

        // Ação que navega pergunta também se o perfil tem a tela de destino:
        // sem ela o clique (no ícone ou na linha, `row-click`) só abria o
        // aviso de acesso negado (#469).
        if ($this->isNav && ltrim($this->permClass, '\\') === ltrim($this->navClass, '\\')) {
            return \Mad\Security\ActionGuard::decideNav($this->permClass, $acao);
        }

        return \Mad\Security\ActionGuard::decide($this->permClass, $acao);
    }

    /**
     * A decisão do perfil sobre esta ação, SEM olhar a linha: allow | hide |
     * disable.
     *
     * Existe separado de {@see isVisible()}/{@see isDisabled()} porque nem toda
     * lista tem linha em PHP: o `<mad-detail-form>` monta as linhas no
     * navegador (Alpine), então os callbacks por linha não rodam ali. Permissão
     * não depende da linha — é da ação — e por isso pode ser respondida assim.
     */
    public function permMode(): string
    {
        return $this->permDecision()['mode'];
    }

    /**
     * A dica do botão recusado ("Sem permissão para excluir"), ou '' quando a
     * ação é permitida. Vira o `title` do botão da linha — que por isso não
     * leva `disabled` (ver stateAttrs()).
     */
    public function denyTitle(): string
    {
        return $this->permDecision()['title'];
    }

    /**
     * Verifica se a ação deve ser exibida para a linha dada.
     *
     * Signature do callable (auto-detecta via reflection):
     *   - 1 arg: fn(array $row): bool   — legado MAD (compat)
     *   - 2 args: fn(?object $object, array $row): bool — compat legado
     *
     * Roda dentro de transação aberta — pode tocar banco livremente.
     */
    public function isVisible(array $row): bool
    {
        // Perfil sem a ação, no modo "ocultos": o botão sai da linha.
        if ($this->permDecision()['mode'] === 'hide') {
            return false;
        }
        if ($this->whenFieldFn !== null && is_callable($this->whenFieldFn)
            && !self::_callRowCallback($this->whenFieldFn, $row)) {
            return false;
        }
        if ($this->whenFn !== null && is_callable($this->whenFn)) {
            return (bool) self::_callRowCallback($this->whenFn, $row);
        }
        self::warnUncallable('display-condition', $this->whenFn, $this->label ?: $this->method);
        return true;
    }

    /**
     * Verifica se a ação está desabilitada para a linha dada.
     * Mesma signature flexivel de isVisible.
     */
    public function isDisabled(array $row): bool
    {
        // Perfil sem a ação, no modo "desabilitados": fica cinza, com a dica.
        if ($this->permDecision()['mode'] === 'disable') {
            return true;
        }
        // Recusada pela `deny-condition` da linha: o servidor também barra.
        if ($this->denyReason($row) !== '') {
            return true;
        }
        if ($this->disabledFn !== null && is_callable($this->disabledFn)) {
            return (bool) self::_callRowCallback($this->disabledFn, $row);
        }
        self::warnUncallable('disabled', $this->disabledFn, $this->label ?: $this->method);
        return false;
    }

    /** @var array<string, true> uma linha de log por condição, por processo */
    private static array $warnedUncallable = [];

    /**
     * Condição configurada que não dá para chamar (método inexistente, sem
     * `static`, privado, classe errada): a ação segue sem a regra, como
     * sempre, mas agora deixa uma pista no log em vez de sumir calada.
     */
    private static function warnUncallable(string $kind, mixed $fn, string $action): void
    {
        if ($fn === null || $fn === '' || is_callable($fn)) {
            return;
        }
        $ref = is_string($fn) ? $fn : get_debug_type($fn);
        $key = $kind . '|' . $ref;
        if (isset(self::$warnedUncallable[$key])) {
            return;
        }
        self::$warnedUncallable[$key] = true;

        error_log(
            '[MadGrid] ação "' . $action . '": ' . $kind . ' "' . $ref . '" não é chamável — '
            . 'a regra foi ignorada. Use um método public static da tela (só o nome) ou Classe::metodo.'
        );
    }

    /**
     * Atributos de ESTADO do botão desta ação na linha (vão crus na tag):
     *
     *  - perfil sem a ação, modo "desabilitados, com dica":
     *    `aria-disabled="true" data-mad-deny` — NUNCA `disabled`. O tema do app
     *    põe `pointer-events:none` em `button:disabled`: o mouse atravessava o
     *    botão, a dica (o `title` = denyTitle()) nunca aparecia e o teclado nem
     *    chegava nele. Assim ele segue focável, o leitor de tela anuncia
     *    "indisponível" e o mad-ui.js barra o clique e mostra a dica;
     *  - `deny-condition` com motivo nesta linha (fw#636): o mesmo
     *    `aria-disabled="true" data-mad-deny` — a dica é o motivo
     *    ({@see tooltip()}/{@see refusalTitle()} com a linha);
     *  - regra da linha (`disabled()` do desenvolvedor): `disabled`, como sempre;
     *  - senão, nada.
     */
    public function stateAttrs(array $row): string
    {
        if ($this->permDecision()['mode'] === 'disable' || $this->denyReason($row) !== '') {
            return 'aria-disabled="true" data-mad-deny';
        }
        if ($this->isDisabled($row)) {
            return 'disabled';
        }

        // Cor livre (color()): só no botão ativo — o cinza do desabilitado é do
        // tema. Vai aqui porque este é o único trecho que TODO desenho de ação
        // (linha, menu do grupo, cartão) já emite cru na tag.
        return $this->color !== '' ? 'style="color:' . $this->color . '"' : '';
    }

    /**
     * Invoca callable de row passando args conforme aridade detectada.
     *   1 arg → callable($linha), ver {@see singleRowArg()}
     *   2+ args → callable(?object $record, array $row)
     *
     * Em caso de duvida, passa 2 args (record, row).
     */
    private static function _callRowCallback(callable $fn, array $row): mixed
    {
        return self::callRowCallback($fn, $row['__record'] ?? null, $row);
    }

    /**
     * Mesma regra de {@see _callRowCallback()}, com o registro explícito —
     * usada também pelo MadKanban, para as duas telas concordarem.
     */
    public static function callRowCallback(callable $fn, ?object $object, array $row): mixed
    {
        try {
            $ref = is_array($fn)
                ? new \ReflectionMethod($fn[0], $fn[1])
                : (is_string($fn) && str_contains($fn, '::')
                    ? new \ReflectionMethod(...explode('::', $fn, 2))
                    : new \ReflectionFunction($fn));
        } catch (\Throwable $e) {
            $ref = null;
        }
        $n = $ref?->getNumberOfParameters() ?? 2;
        if ($n <= 1) {
            return call_user_func($fn, self::singleRowArg($ref, $object, $row));
        }
        return call_user_func($fn, $object, $row);
    }

    /**
     * O que entregar a um callable de UM parâmetro.
     *
     *  - tipado `array` (o contrato documentado, `podeAprovar(array $row)`):
     *    a linha em array, como sempre;
     *  - sem tipo: o registro, quando ele também atende `$row['campo']`
     *    (model Eloquent). O stub do Studio (`metodo($object)`) e o método
     *    do "Configurar expressão" (`return ($row->status == 'x');`) leem a
     *    linha como objeto — com o array, `$row->status` derrubava a tela;
     *  - tipado objeto/classe: o registro.
     *
     * Sem registro (linha que veio de array), sempre o array.
     */
    private static function singleRowArg(?\ReflectionFunctionAbstract $ref, ?object $object, array $row): mixed
    {
        $param = $ref?->getParameters()[0] ?? null;
        if ($object === null || $param === null) {
            return $row;
        }
        $type = $param->getType();
        if ($type === null) {
            return $object instanceof \ArrayAccess ? $object : $row;
        }
        $names = [];
        foreach ($type instanceof \ReflectionNamedType ? [$type] : $type->getTypes() as $t) {
            if ($t instanceof \ReflectionNamedType) {
                $names[] = strtolower($t->getName());
            }
        }

        return array_intersect($names, ['array', 'iterable', 'mixed']) !== [] ? $row : $object;
    }

    /**
     * Retorna a classe CSS de variante do botão.
     */
    public function btnClass(): string
    {
        if ($this->isDanger)  return 'mad-dg-action-btn mad-dg-action-danger';
        if ($this->isPrimary) return 'mad-dg-action-btn mad-dg-action-primary';
        if ($this->variant !== '') return 'mad-dg-action-btn mad-dg-action-' . $this->variant;
        return 'mad-dg-action-btn';
    }

    /**
     * Classe do item no menu de um grupo de ações: o texto vermelho do
     * `danger` e, agora, verde/amarelo/azul de `success`/`warning`/`info`
     * (`ghost` e `primary` ficam como o item neutro, como no histórico).
     */
    public function menuClass(): string
    {
        if ($this->isDanger) return 'mad-dg-dropdown-item mad-dg-dropdown-danger';
        if (in_array($this->variant, ['success', 'warning', 'info'], true)) {
            return 'mad-dg-dropdown-item mad-dg-dropdown-' . $this->variant;
        }
        return 'mad-dg-dropdown-item';
    }

    /** Classe do botão da ação no modo cartão (mesmas variantes do botão da linha). */
    public function cardClass(): string
    {
        if ($this->isDanger) return 'mad-dg-card-action mad-dg-card-action-danger';
        if ($this->variant !== '') return 'mad-dg-card-action mad-dg-card-action-' . $this->variant;
        return 'mad-dg-card-action';
    }

    /** Ícones de abrir/ver/editar: a ação só mostra o registro (fw#495). */
    private const OPEN_ICONS = [
        'eye', 'scan-eye', 'view', 'pencil', 'pen', 'pen-line', 'edit', 'edit-2', 'edit-3', 'square-pen',
        'file-text', 'file-search', 'folder-open', 'external-link', 'maximize', 'maximize-2',
        'arrow-right', 'chevron-right', 'search', 'info',
    ];

    /**
     * A ação abre o registro (navega, ou tem ícone de ver/editar)? No cartão do
     * celular (fw#495) só ela vira o toque no cartão sem `row-click`: tocar
     * num cartão nunca dispara "Aprovar" ou "Baixar" sem botão à vista.
     */
    public function opensRecord(): bool
    {
        return !$this->isDanger && ($this->isNav || in_array(strtolower($this->icon), self::OPEN_ICONS, true));
    }
}
