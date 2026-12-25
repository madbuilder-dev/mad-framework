<?php
namespace Mad\Form;
use Mad\Component\MadComponent;
use Mad\Component\MadRenderContext;
use Mad\Http\MadResponse;
use Mad\Service\MadUploadStorage;
use Mad\Ui\MadToast;


/**
 * MadForm — objeto de valor para formulários de MadComponent.
 *
 * Uso como propriedade pública do componente:
 *
 *   class ClienteForm extends MadComponent
 *   {
 *       public MadForm $form;
 *
 *       public function mount(array $params = []): void
 *       {
 *           $this->form = new MadForm('form');
 *       }
 *
 *       public function onEdit(int $id): void
 *       {
 *           $record = Cliente::find($id)->toArray();
 *           $this->form->fill($record);
 *       }
 *
 *       public function salvar(): MadResponse
 *       {
 *           $data = $this->form->getData();    // retorna object (cached)
 *           // $data->data_nasc  → 'yyyy-mm-dd'
 *           // $data->ativo      → '1' ou '0'
 *
 *           // Popular o model direto:
 *           $this->form->fillRecord($record);
 *           $record->save();
 *       }
 *   }
 */
class MadForm
{
    use MadFormUploadList;
    use MadFormRowsSource;
    use MadFormRowsCheck;
    use MadFormKeylessRows;

    /** Nome do formulário — usado como prefixo no contexto de render. */
    public string $name;

    /** Campos do formulário: ['campo' => valor, ...] */
    public array $fields = [];

    /**
     * Bucket de options para campos de coleção (combo, radio, checkbox-group,
     * multi-entry, sort-list, checklist).
     *
     *   ['unit_id' => ['1' => 'Matriz', '2' => 'Filial'], ...]
     *
     * Preenchido via `$this->form->setItems($name, $items, $selected = null)`.
     * Quando alterado durante uma action, o MadComponentHandler detecta o diff
     * no auto-bind e emite a op `reload_*` correspondente ao tipo do campo.
     */
    public array $items = [];

    /**
     * Placeholders por campo (opcional, usado apenas pelo combo).
     *
     *   ['unit_id' => '— Selecione —']
     */
    public array $placeholders = [];

    /**
     * Elementos escondidos no DOM. Map `nome => scope`, onde scope ∈ 'field' | 'btn' | 'tab' | 'row'.
     *
     *   ['nome' => 'field', 'abaExtras' => 'tab', 'row-abc' => 'row']
     *
     * Alterado via `$this->form->hide($name, $scope = 'field')` / `show(...)`.
     * Diff detectado pelo MadComponentHandler → emite ops `mad_hide` / `mad_show`.
     */
    public array $hidden = [];

    /**
     * Campos em modo read-only (valor continua indo no POST).
     *
     *   ['email' => true, ...]
     *
     * Alterado via `$this->form->readonly($name)` / `editable($name)`.
     * Diff → op `mad_readonly`.
     */
    public array $readonly = [];

    /**
     * Botões desabilitados (bloqueiam clique — diferente do readonly de campo).
     *
     *   ['btn_salvar' => true, ...]
     *
     * Alterado via `$this->form->disable($name)` / `enable($name)`.
     * Diff → op `mad_disabled`. Aplica o atributo `disabled` em `button[data-mad-btn="X"]`.
     */
    public array $disabled = [];

    /**
     * Formulário em leitura (fw#498): '' = edição, 'all' = rótulo e valor em
     * todos os campos ("—" no vazio), 'filled' = só os preenchidos.
     * Alterado via `$this->form->readMode()`; a tag `<mad-form read>` faz o mesmo.
     */
    public string $readMode = '';

    /**
     * Ops fl_combo pendentes geradas por setItems('campo[]').
     * Coletadas pelo MadComponentHandler após a action e mescladas no response.
     * Não serializada (consumida no mesmo request).
     */
    private array $_pendingFlOps = [];

    /**
     * Campo que deve receber o cursor (`focus()`). Vale para UMA resposta: não
     * entra no estado serializado, senão o foco voltaria a cada ação.
     */
    private ?string $_pendingFocus = null;

    /**
     * Campo marcado com `autofocus` no Blade. Só a ABERTURA da tela o usa, e
     * só quando o código não chamou `focus()`: num redesenho depois de uma
     * ação ele não rouba o cursor de onde o usuário está.
     */
    private ?string $_autofocus = null;

    /**
     * Valores oferecidos aos campos vazios do cadastro novo: os parâmetros que
     * a listagem de onde o "Novo" saiu repassou (`_forward_param_*`, ver
     * MadComponent::_offerForwardParams). Valem só para o desenho de abertura
     * e não entram no estado — ver offerValues().
     *
     * @var array<string,string>
     */
    private array $_offered = [];

    /** Cache do resultado de getData() — invalidado ao alterar fields. */
    private ?object $_dataCache = null;

    /**
     * Escopo do editor de detail-form ativo durante um `mad:change` disparado
     * dentro de `<mad-detail-fields>` — ver beginDetailScope()/endDetailScope().
     * Não serializado: vive só dentro do request da action.
     */
    private ?string $_detailScope = null;

    /** Campos do editor do detail como chegaram do cliente (base do diff). */
    private array $_detailScopeInput = [];

    /** Campos do master guardados enquanto o escopo do detail está aberto. */
    private array $_detailScopeBackup = [];

    /** Record passado ao fill() — usado pelo Blade para auto-load de details. */
    private ?object $_sourceRecord = null;

    /** @var array<string, callable> Hook pre-store por detail: fn($detalhe, $mestre, $formRow): void */
    private array $_detailSaveHooks = [];

    /** @var array<string, callable> Hook de transform no load: fn($detalhe, $mestre): array */
    private array $_detailLoadHooks = [];

    /**
     * O que ESTE formulário entregou ao navegador, por componente que grava em
     * outra tabela (Lista de itens, Detail Form, Upload Múltiplo em modo
     * tabela, seleção múltipla em mode=table e a coluna Arquivos de uma Lista
     * de itens):
     *
     *   [nome => ['p' => chave do pai, 'k' => [chave da linha => __id da linha]]]
     *
     * (no Upload a "chave" é o caminho do arquivo e o valor fica vazio; na
     * seleção múltipla é a chave do item marcado; na coluna Arquivos há uma
     * entrada por célula — ver _cellKnownName() —, o "pai" é a linha da lista
     * e a chave é a do arquivo. `u`, quando existe, marca as chaves que um
     * Salvar criou e cuja transação ainda não confirmou; `g`, as linhas que o
     * próprio usuário removeu NESTA tela por outro componente — ver
     * _remember().)
     *
     * Vale também para o que é gravado na PRÓPRIA coluna do registro, onde não
     * há linha por item: a seleção múltipla por vírgula (chave = item que o
     * campo desenhou marcado), o Upload Múltiplo por vírgula (chave = caminho)
     * e o campo de arquivo único (no máximo UMA chave: o caminho que a tela
     * tem, e como valor a impressão digital do arquivo quando foi esta tela
     * que o gravou; `v` é o valor que o formulário guardava para o campo
     * quando a tela foi desenhada — ver _fileValueUntouched()). O "pai" é o
     * próprio registro, e o Salvar compara com o que está na coluna NA HORA.
     *
     * É a base do reconcile do Salvar: ele só apaga o que está AQUI e não
     * voltou no POST — a linha que a tela mostrou e o usuário removeu. "Tudo o
     * que não veio" inclui o que a tela nunca carregou (leitura que falhou,
     * registro errado no estado, linha que outra pessoa ou outro componente
     * incluiu depois): isso não é pedido de exclusão de ninguém.
     *
     * Viaja no estado cifrado da tela (toArray/fromArray), separado de
     * `$fields`: as linhas em `$fields` são as que o navegador manda a cada
     * ação, e uma lista que o cliente reescreve não serve de prova do que o
     * servidor entregou. Só o próprio formulário escreve aqui — ao carregar as
     * linhas do banco e depois de gravá-las.
     *
     * Duas outras coisas moram aqui, pelo mesmo motivo (só o estado cifrado
     * atravessa de uma requisição para a outra, e o navegador não o reescreve):
     *
     *   - sob o nome reservado LOADED, o que veio do REGISTRO no `fill()`:
     *     `p` = tabela#chave do registro, `k` = [coluna => impressão digital do
     *     valor carregado]. É por ela que o Salvar distingue o valor que só
     *     está no formulário porque veio do registro (e ninguém mexeu) do
     *     valor que o código da tela atribuiu — ver _untouchedLoaded();
     *   - em `hc` e `h`, por detail, como estavam NO BANCO as colunas da linha
     *     que a grade não mostra: `hc` = essas colunas, `h` = chave da linha =>
     *     a impressão digital de cada uma, na ordem de `hc` — ver
     *     noteDetailColumns() e, na lista gravada à mão, _noteHandColumns().
     *     (Sem `hc`, `h` é a base de uma tela aberta antes: uma impressão só
     *     por linha — ver _withoutUntouchedRowValues());
     *   - sob o nome reservado DECLARED, o que a TELA declarou: `k` = os campos
     *     do formulário (nome => 1), `z` = os que são Editor HTML (nome => 1) e
     *     `d` = por Lista de itens / Detail Form, as colunas que ele tem (`c`),
     *     as que são Editor HTML (`z`), o Model e a chave estrangeira com que
     *     foi desenhado (`m`, `f`), a chave da linha (`pk`) e as impressões
     *     digitais do que o servidor ENTREGOU nas colunas fora da grade (`s`),
     *     as colunas de arquivo (`fc`) e os caminhos entregues nelas (`fd`);
     *     `fv` = os campos de arquivo (nome => 'f' arquivo, 'i' imagem, 'm'
     *     Upload Múltiplo), cujo caminho não é aceito do navegador — ver
     *     _fileValueRefusal(); `ab` = de cada um desses Uploads, se é o botão de
     *     anexo — ver _declareAttachButton(). O que o botão gravou fica em `a`,
     *     na entrada do campo (caminho => impressão do arquivo), fora de `k`.
     *     É por ela que o formulário só aceita do navegador o que a tela tem —
     *     ver takesFromBrowser() e takeRowsFromBrowser() — e que o conteúdo de
     *     um Editor HTML é limpo sem depender do token `__mad_form`, que é o
     *     navegador quem devolve — ver cleanFromBrowser();
     *     em `cl`, por checklist que o código da tela grava, o Model das
     *     opções, o rótulo, o nome da aba e a lista de marcas que ele mostra —
     *     ver checklistDrawn();
     *   - sob o prefixo reservado VALUES + nome da fonte, o que a tela carregou
     *     de uma tabela chave-valor (preferências, parâmetros): `p` = a fonte,
     *     `k` = [chave => impressão digital do valor gravado]. É por ela que a
     *     tela de configuração grava só o que mudou nela — ver valuesLoaded()
     *     e valuesChanged();
     *   - sob o prefixo reservado MARKS + nome da lista, as marcas que um
     *     checklist gravado pelo código da tela mostrou: `p` = o pai, `k` =
     *     [item => ''] (`'n'` = ligação que o checklist não desenhou). É por
     *     ela que o `saveChecklist()` só inclui o que foi marcado nesta tela e
     *     só remove o que foi desmarcado nela — ver marksLoaded(),
     *     marksShown() e checklistDrawn().
     *
     * @var array<string, array{p: string, k: array<int|string, string|int>, u?: array<int|string, int>, g?: array<int|string, int>, h?: array<int|string, string>, d?: array<string, array<string,mixed>>}>
     */
    private array $_known = [];

    /**
     * Colunas dbcombo da Lista de itens com `:filters` (fw#378): a assinatura
     * do que cada uma desenhou no último HTML entregue — os filtros avaliados
     * e as opções. Os filtros enxergam o estado da tela (`$recordId`): depois
     * do Salvar de um registro novo eles mudam, e a coluna tem de passar a
     * listar o que é do registro gravado. Só existe para quem usa `:filters`.
     *
     * @var array<string, string>  "lista/coluna" => assinatura
     */
    private array $_flFiltered = [];

    /**
     * O que as colunas com `:filters` desenharam NESTE render: opções (null
     * quando a coluna depende de outra coluna da linha — a lista é por linha)
     * e token da cascata ('' sem `depends-on`).
     *
     * @var array<string, array{list: string, col: string, options: ?array, token: string}>
     */
    private array $_flFilteredNow = [];

    /** Nome reservado, em `$_known`, do que veio do registro no `fill()` (não é nome de campo). */
    private const LOADED = '@record';

    /** Nome reservado, em `$_known`, do que a TELA declarou: campos e colunas dos detalhes (não é nome de campo). */
    private const DECLARED = '@fields';

    /**
     * Nome reservado, em `$_known`, dos campos de arquivo com `storage="db"`:
     * de qual registro é o arquivo que a tela mostra (`r`, ver
     * MadDbFile::reference()) ou a cópia de trabalho dele (`h`, de quem: `u`),
     * e o tipo (`t`). `old` = o estado não diz de qual registro é: a tela
     * precisa ser recarregada. Lista vazia = o campo não tem arquivo.
     */
    private const DB_FILES = '@db-files';

    /** @var array<string, mixed> o valor dos campos DB_FILES como o servidor os abriu neste pedido */
    private array $_dbFilesOpened = [];

    /** Nome reservado, em `$_known`, do registro que o `save()` gravou por último (`tabela#chave`). */
    private const SAVED = '@saved';

    /**
     * Nome reservado, em `$_known`, dos campos de bloco com "Visível para"
     * (`visible-groups`/`visible-users`, fórum #346) que o usuário da tela NÃO
     * vê, com a regra: `[campo => ['g' => grupos, 'u' => logins]]`.
     */
    private const DENIED = '@denied';

    /**
     * Nome reservado, em `$_known`, dos campos com "Somente leitura para"
     * (`readonly-groups`/`readonly-users`, fórum #496), com a regra e o valor
     * padrão literal da tag: `[campo => [hash => ['g' => …, 'u' => …, 'd' => …]]]`.
     */
    private const RO_FOR = '@rofor';

    /** Nome reservado, em `$_known`: o registro que a tela tem aberto. Ver MadFormRowsSource. */
    private const ROWS_OPEN = '@open';

    /** Nome reservado, em `$_known`: os registros que o formulário gravou. Ver MadFormRowsSource. */
    private const ROWS_SAVED = '@stored';

    /** Tipo com que `<mad-html-editor-field>` se registra (MadFormRegistry::register). */
    private const HTML_EDITOR = 'html-editor';

    /**
     * O estado veio de uma tela aberta ANTES de o formulário anotar o que ela
     * declara (não tem DECLARED): segue aceitando do navegador como sempre, até
     * a tela ser recarregada. Sem isto o primeiro Salvar depois de atualizar o
     * framework recusaria todo campo escrito à mão. Não serializado.
     */
    private bool $_openedBefore = false;

    /**
     * `<mad-detail-fields>` que está sendo desenhado: os campos registrados
     * agora são colunas da LINHA daquele detalhe, não campos do formulário.
     */
    private ?string $_editorScope = null;

    /** @var array<string, array<string,int>> campos do editor de cada detalhe neste render (detalhe => [campo => 1]) */
    private array $_editorFields = [];

    /**
     * Seleções múltiplas do editor de cada detalhe neste render: de onde saem
     * as opções (detalhe => [campo => anotação, no formato de `@fields.q`]).
     * Vão para `@fields.d[detalhe].q` em declareDetail(). Não serializado.
     *
     * @var array<string, array<string, array<string,mixed>>>
     */
    private array $_editorSources = [];

    /**
     * Imagens guardadas na coluna da linha, do editor de cada detalhe neste
     * render (detalhe => [campo => limites, no formato de `@fields.i`]). Vão
     * para `@fields.d[detalhe].i` em declareDetail(). Não serializado.
     *
     * @var array<string, array<string, array<string,mixed>>>
     */
    private array $_editorImages = [];

    /** @var array<string,string> chave da linha de uma lista carregada à mão (`loadDetailRows`), até a lista ser desenhada */
    private array $_detailKeyHints = [];

    /**
     * Ligações (`data-mad-model`, `$set`) e listas que o render em curso
     * desenha FORA deste formulário — dentro do editor de um detalhe ou de uma
     * tela embutida —, por nome e quantas vezes. Ver skipInScan(). Não
     * serializado.
     *
     * @var array{fields: array<string,int>, lists: array<string,int>}
     */
    private array $_scanSkip = ['fields' => [], 'lists' => []];

    /**
     * Linhas que o render EM CURSO está entregando, por detalhe: impressão
     * digital das colunas fora da grade de cada uma. Só vale se este HTML for
     * mesmo para o navegador (renderDelivered). Não serializado.
     *
     * @var array<string, array<string,int>>
     */
    private array $_renderingRows = [];

    /**
     * Impressão das colunas de arquivo de cada detalhe que o render EM CURSO
     * desenhou (declareDetailFiles). Vira `fpd` — a do último render entregue
     * ao navegador — só quando o HTML é entregue (renderDelivered). Não
     * serializado.
     *
     * @var array<string,string>
     */
    private array $_renderingDetailFiles = [];

    /**
     * Caminhos que as colunas de arquivo de cada detalhe estão entregando no
     * render EM CURSO (impressão de cada um — ver _cellPathPrints). Vira `fd`
     * só quando o HTML é entregue (renderDelivered). Não serializado.
     *
     * @var array<string, array<string,int>>
     */
    private array $_renderingFileCells = [];

    /**
     * Detalhes cujas linhas o Salvar NÃO gravou porque o formulário recebido os
     * descreve de outro jeito (nome => rótulo da lista, '' sem rótulo). Vira um
     * aviso na resposta da ação (getPendingFlOps). Não serializado.
     *
     * @var array<string,string>
     */
    private array $_detailNotSaved = [];

    /**
     * O que chegou do navegador nesta requisição e NÃO foi aceito: nome =>
     * motivo. Lido pelo MadComponent para o aviso no log. Não serializado.
     *
     * @var array<string,string>
     */
    private array $_refused = [];

    /**
     * Imagem nova recusada nesta requisição (campo => motivo): o Salvar a
     * devolve como erro no campo, em vez de gravar o resto e dizer "salvo"
     * com a imagem antiga no lugar. Não serializado.
     *
     * @var array<string,string>
     */
    private array $_imageRefused = [];

    /** @var array<string,true> campos que o CÓDIGO atribuiu nesta requisição (`set()`, extras do `fill()`) */
    private array $_assignedNow = [];

    /** @var array<string,true> campos cuja seleção o CÓDIGO pôs com `setItems($campo, $itens, $selecao)` nesta requisição */
    private array $_choiceSetNow = [];

    /**
     * Cada checklist como o render em curso o desenhou: os itens (com as
     * células prontas), as marcas, a coluna da chave e se as marcas moram em
     * tabela de ligação. Ver checklistContent(). Não serializado.
     *
     * @var array<string, array{items: list<array<string,mixed>>, selected: list<string>, key: string, table: bool}>
     */
    private array $_checklistsDrawn = [];

    /** Os outros campos de várias escolhas deste render: marcas e gravação em tabela (ver choiceMarks). */
    private array $_choicesDrawn = [];

    /** Desenhando as células de um checklist? E de um registro que a ação acabou de abrir? */
    private bool $_drawingCells = false;
    private bool $_cellsOfAnother = false;

    /** O checklist cujas células estão sendo desenhadas, e se são as das linhas que a resposta leva (ver checklistRowsSent). */
    private string $_cellsField = '';
    private bool $_cellsSent = false;

    /** A célula em desenho esconderia um valor que a pessoa pôs e ainda não salvou? E os campos que ela declarou. */
    private bool $_cellHides = false;
    private array $_cellNames = [];

    /** @var array<string,true> o HTML das células que declararam campo, ou `checklist|item` da que não foi (ver cellHides) */
    private array $_fieldCells = [];

    /** @var array<string,string> lista de marcas => o registro dela antes desta requisição */
    private array $_marksBefore = [];

    /** @var array<string,true> campos que este render desenhou fora das células: a célula de mesmo nome não os toma (ver declareField) */
    private array $_outsideCells = [];

    /** As linhas de checklist que a resposta leva: campo => [itens, coluna da chave, lista]. Ver _noteBareRows. */
    private array $_rowsDelivered = [];

    /**
     * As linhas que o `reloadChecklist()` da ação leva, por checklist, e as
     * mesmas com as células prontas.
     *
     * @var array<string, array{sent: list<mixed>, marks: bool, rows?: list<array<string,mixed>>}>
     */
    private array $_checklistsSent = [];

    /**
     * O que a ação desta requisição fez com o formulário: os campos antes dela
     * (já com o que o navegador mandou) e depois, os que o código pôs, e o
     * registro aberto antes e depois. Null fora de uma ação. Ver actionEnded().
     *
     * @var array{before: array<string,mixed>, after: array<string,mixed>, asked: array<string,true>, from: string, to: string}|null
     */
    private ?array $_action = null;

    /** @var array<string,true> campos que o CÓDIGO leu com `get()` ou validou nesta requisição */
    private array $_usedNow = [];

    /**
     * O código da tela leu o formulário INTEIRO nesta requisição (`getData()`,
     * `getDataRaw()`): o valor de qualquer campo pode ter seguido por ali,
     * com o nome montado (`'c_' . $chave`) que a busca no fonte não acha
     * (fw#473). O campo sem coluna não vira o aviso "Valor não gravado".
     */
    private bool $_readAllNow = false;

    /**
     * O que o usuário digitou e este Salvar NÃO gravou: campos do formulário
     * (nome => rótulo e tabela) e colunas de lista (lista => [coluna => tabela]) que
     * não são coluna da tabela. Vira um aviso na resposta da ação
     * (getPendingFlOps). Não serializado.
     *
     * @var array{fields: array<string, array{label: string, table: string}>, rows: array<string, array<string,string>>}
     */
    private array $_notStored = ['fields' => [], 'rows' => []];

    /** @var array<string,true> campos que algum registro ACEITOU neste Salvar (`fillRecord()` em mais de um registro) */
    private array $_storedNow = [];

    /**
     * Campos da tela ligados a uma coluna que EXISTE no registro e que ele não
     * aceita da tela — fora do `$fillable` / em `$guarded`, ou a chave e as
     * colunas de controle que o formulário não grava (_withoutScreenGuarded) —
     * com um valor que o usuário trocou: o registro, o valor de antes e o
     * rótulo. Conferidos no fim da ação (_settleGuardedTyped): a coluna que
     * continua com o valor de antes vira o aviso "Valor não gravado". Não
     * serializado.
     *
     * @var array<string, array{record: \Illuminate\Database\Eloquent\Model, before: mixed, label: string, table: string, committed: bool}>
     */
    private array $_guardedTyped = [];

    /** @var array<string,true> seleções por vírgula cujas marcas novas o `fillRecord()` em curso já conferiu na fonte das opções */
    private array $_selectionChecked = [];

    /**
     * @var array<string,true> campos que um Salvar anterior pode ter recusado e que este deixou passar — o campo gerado sem coluna
     *      (sem valor digitado) e a seleção em outra tabela cujas marcas passaram na regra de referência: a mensagem de erro anterior é limpa
     */
    private array $_passedNow = [];

    /** @var array<string,string> escolhas do navegador conferidas na lista do campo nesta requisição: campo => valor (ver noteBrowserValue) */
    private array $_verifiedNow = [];

    /** @var array<string, array<string,true>|null> colunas da tabela (minúsculas), por "conexão|tabela"; null = não deu para ler */
    private array $_tableColumnsCache = [];

    /**
     * `required` de campo que a TELA não tem, guardado pelo `validate()` para o
     * `save()` conferir com o registro na mão (fw#373). Não serializado.
     *
     * @var array{rules: array<string,mixed>, messages: array, attrs: array, fields: list<string>, known: list<string>}|null
     */
    private ?array $_offScreenRequired = null;

    /** @var array<string,string|null> fonte PHP da tela e das classes do app de que ela herda, por arquivo */
    private static array $_screenSourceCache = [];

    /**
     * Linhas de cada detail como o autoLoadDetailRows() as leu do banco NESTE
     * render (só os atributos do Model, antes do hook de carga e das colunas
     * de exibição): nome => ['p' => pai, 'rows' => [chave => atributos]].
     * Consumido por noteDetailColumns(). Não serializado.
     *
     * @var array<string, array{p: string, rows: array<int|string, array<string,mixed>>}>
     */
    private array $_loadedRows = [];

    /**
     * Linhas que o CÓDIGO da tela leu do banco com `loadDetailRows()` sem
     * dizer em qual lista vão (o retorno é entregue pela prop `:rows`): ficam
     * aqui até a lista que as desenha se apresentar — ver _adoptHandLoad().
     * Não serializado.
     *
     * @var list<array<string,mixed>> cada uma no formato de `$_loadedRows`, com `hand`, `ids`, `w` e `pk`
     */
    private array $_handLoads = [];

    /**
     * Base das linhas de cada lista gravada à mão que o render EM CURSO
     * desenhou com o que o `loadDetailRows()` leu agora — no formato de
     * `$_known` (`p`, `k`, `h`, `hc`, `w`). Só vira a base da tela quando as linhas
     * chegam de fato ao navegador: o HTML entregue (renderDelivered) ou um
     * `setRows()` na resposta (rowsSent). Não serializado.
     *
     * @var array<string, array{p: string, k: array<int|string,string>, h: array<int|string,string>, hc: list<string>, w: string}>
     */
    private array $_handBase = [];

    /** @var array<string,true> listas cujas linhas a resposta desta ação troca por inteiro (`setRows()`) */
    private array $_rowsReplaced = [];

    /**
     * O que este Salvar NÃO regravou porque outra tela já tinha removido:
     * linhas (o texto que a tela mostrava nelas — ou a posição, na linha sem
     * texto), nomes dos anexos e, por campo de seleção múltipla em outra
     * tabela, quantas marcas. Vira um aviso na resposta da ação
     * (getPendingFlOps). Não serializado.
     *
     * @var array{rows: list<int|string>, files: list<string>, options: array<string,int>}
     */
    private array $_goneNotice = ['rows' => [], 'files' => [], 'options' => [], 'locked' => false];

    /**
     * O que outra aba ou outra pessoa marcou, desmarcou e mudou nos dados de
     * um item, numa lista de marcas gravada pelo código da tela, enquanto esta
     * tela estava aberta — por lista (o nome dela na tela; '' = sem nome
     * conhecido): nomes dos itens (nome => true) e quantos outros sem nome
     * conhecido. Vira um aviso na resposta da ação (getPendingFlOps). Não
     * serializado.
     *
     * @var array<string, array<string, array{names: array<string,true>, more: int}>>
     */
    private array $_marksNotice = [];

    /**
     * Abas desenhadas neste render: nome => o texto da aba. É o nome de um
     * checklist sem rótulo no aviso das marcas (ver tabPanelRendered). Não
     * serializado.
     *
     * @var array<string,string>
     */
    private array $_tabLabels = [];

    /** Checklists cuja aba este render já anotou (a mais interna vale). Não serializado. @var array<string,true> */
    private array $_tabbed = [];

    /** Lista de marcas lida nesta requisição => o checklist que a desenhou ('' = mais de um). Não serializado. @var array<string,string> */
    private array $_marksClaims = [];

    /**
     * Linhas filhas que o Upload Múltiplo em modo tabela criou ou apagou NESTE
     * Salvar, por classe do Model e pai. Uma Lista de itens / Detail Form sobre
     * a mesma tabela consulta: não apaga o anexo que acabou de nascer nem
     * recria a linha do anexo que o usuário acabou de remover.
     *
     * @var array<string, array{created: array<string,true>, gone: array<string,true>}>
     */
    private array $_rowsTouched = [];

    /**
     * Caminhos de arquivo que ESTE Salvar gravou no disco. A remoção adiada
     * (_discardFile) consulta antes de apagar: com `file-name="original"` ou
     * `"record"` o arquivo novo ocupa o caminho do que foi removido, e o que
     * está lá na hora de apagar é o novo. Não serializado.
     *
     * @var array<string,true>
     */
    private array $_filesStored = [];

    /**
     * Colunas de arquivo em disco que a tela tem, por tabela: com um arquivo em
     * duas colunas, tirá-lo de uma não o apaga da outra. Não serializado.
     *
     * @var array<string, array<string,true>>
     */
    private array $_diskColumns = [];

    /**
     * Arquivos a conferir no fim do save() sem transação: [linha, coluna,
     * caminho, banco]. Vazio fora dele.
     *
     * @var list<array{0: object, 1: string, 2: string, 3: string}>
     */
    private array $_discards = [];

    /** Dentro do save(), do preenchimento ao último item gravado. */
    private bool $_storing = false;

    /**
     * Arquivos a conferir mais tarde: transação aberta (ou o próprio formulário,
     * para o fim da requisição) => formulário => leva. Fora do objeto: o
     * formulário pode ser serializado.
     *
     * @var \WeakMap<object, \WeakMap<self, \ArrayObject<int, array{0: object, 1: string, 2: string, 3: string}>>>|null
     */
    private static ?\WeakMap $_discardBatches = null;

    /**
     * Linhas que o Upload Múltiplo em modo tabela criou neste pedido, por
     * tabela, pai, campo e arquivo recebido (_addedUploadKey). Não serializado.
     *
     * @var array<string, object>
     */
    private array $_uploadsAdded = [];

    /**
     * Ligações (tabela pivô) que um campo de seleção múltipla em mode=table leu
     * do banco NESTE render (null = a leitura falhou) — entre o pivotLoaded() e
     * o pivotShown() do mesmo campo. Não serializado.
     *
     * @var array<string, array{p: string, links: list<string>|null}>
     */
    private array $_pivotRead = [];

    /**
     * O que o render EM CURSO está desenhando para os componentes que leem o
     * banco a cada render (seleção múltipla em mode=table, coluna Arquivos da
     * Lista de itens, Upload Múltiplo em modo tabela num redesenho), no
     * formato de `$_known`. Só vira o que o formulário
     * entregou se este HTML for de fato para o navegador — ver
     * renderDelivered(). Não serializado.
     *
     * Com `add`, as chaves são ACRESCENTADAS ao que já foi entregue (seleção que
     * não veio do banco neste render); sem ele, substituem.
     *
     * @var array<string, array{p: string, k: array<int|string, string>, add?: bool}>
     */
    private array $_rendering = [];

    /**
     * O que os campos gravados na própria coluna passam a "ter" depois deste
     * Salvar (seleção por vírgula, arquivo único): nome => [chaves, criadas
     * agora]. Só vira base DEPOIS de o registro ser gravado — ver
     * _baseUpdate() / _applyBaseUpdates(). Não serializado.
     *
     * @var array<string, array{k: array<int|string,string>, u: list<int|string>, file: bool, saved?: array<string,string>}>
     */
    private array $_baseUpdates = [];

    /** O `save()` está em curso (o registro ainda vai ser gravado por ele)? */
    private bool $_saving = false;

    /** Cache normalizado de $_FILES['mad_fl_files'] (uploads por-linha de details). */
    private ?array $_madFlFilesCache = null;

    /** @var array<string, array<string, array{nullable:bool, numeric:bool}>> colunas da tabela, por "conexão|tabela" — ver _columnInfo() */
    private array $_columnInfoCache = [];

    /** @var array<string, array<string,mixed>>|null schema do Salvar em curso — ver _numericEmptyNotNull() */
    private ?array $_saveSchema = null;

    /** @var array<string,bool> a tabela do model filho tem a coluna da chave? — ver _detailHasKeyColumn() */
    private array $_detailKeyColumnCache = [];

    public function __construct(string $name = 'form')
    {
        $this->name = $name;
    }

    // ── API de instância ──────────────────────────────────────────────────────

    /**
     * Popula os campos com dados vindos do banco de dados.
     * Aceita array ou objeto (model Eloquent, stdClass, etc.).
     *
     * Campos BLOB (storage="db") são tratados automaticamente durante o render
     * pelo componente Blade file-field — ver {@see dbFile()}.
     *
     *   $this->form->fill($pedido);                       // objeto direto
     *   $this->form->fill($pedido, ['frete' => '0']);     // objeto + extras/defaults
     *   $this->form->fill(['nome' => 'João']);            // array como antes
     */
    public function fill(array|object $data, array $extra = []): void
    {
        // Registro que já existe no banco: o formulário anota o que veio dele.
        // É o que permite ao Salvar não regravar a coluna que a tela não tem
        // e em que ninguém mexeu (ver _untouchedLoaded). Array, objeto que não
        // é Model e registro novo não deixam anotação: são valores que o
        // código está pondo no formulário, e continuam sendo gravados.
        $ref    = null;
        $object = is_object($data) ? $data : null;
        $this->_rowsFilled($object);
        if ($object !== null) {
            $this->_sourceRecord = $data;
            $ref  = self::_recordRef($data);
            $data = method_exists($data, 'toArray') ? $data->toArray() : (array) $data;
        }

        $loaded = [];
        foreach ($data as $key => $value) {
            $this->fields[$key] = $value;
            $this->_dropBrowserChoice((string) $key);
            if ($ref !== null) {
                $loaded[$key] = self::_fingerprint($value);
            } else {
                unset($this->_known[self::LOADED]['k'][$key]);
                $this->_assignedNow[(string) $key] = true;
            }
        }
        if ($ref !== null) {
            $this->_known[self::LOADED] = ['p' => $ref, 'k' => $loaded, 'b' => self::_recordHome($this->_sourceRecord), 'c' => $this->_sourceRecord::class];
            // Há coluna que pode ser arquivo guardado no banco: o campo dela pode
            // ser desenhado só num pedido seguinte, e precisa saber de onde ler.
            if ($this->_mayHoldFile($data) && ($origin = \Mad\Service\MadDbFile::reference($this->_sourceRecord, (string) $this->_sourceRecord->getKeyName())) !== null) {
                $this->_known[self::LOADED]['o'] = $origin;
            }
            unset($this->_known[self::SAVED]); // abriu outro registro: vale este
        }
        if ($object !== null || $this->_sourceRecord === null) {
            $this->_uploadsFilled(array_map('strval', array_keys($data)), $object, $ref);
        }

        // Os extras são do código da tela (padrões, conversões de unidade).
        foreach ($extra as $key => $value) {
            $this->fields[$key] = $value;
            $this->_dropBrowserChoice((string) $key);
            unset($this->_known[self::LOADED]['k'][$key]);
            $this->_assignedNow[(string) $key] = true;
        }

        $this->_dataCache = null;
    }

    /**
     * O campo é coluna que não sai do servidor ({@see \Mad\Security\RecordOutput})
     * no registro que o fill() abriu nesta requisição?
     */
    public function holdsGuarded(string $field): bool
    {
        return $this->_sourceRecord instanceof \Illuminate\Database\Eloquent\Model
            && in_array($field, \Mad\Security\RecordOutput::columnsOf($this->_sourceRecord), true);
    }

    /**
    /**
     * Retorna os dados transformados de acordo com o schema do formulário.
     *
     * - Campos date: dd/mm/yyyy → database_mask (padrão yyyy-mm-dd)
     * - Campos datetime: dd/mm/yyyy HH:MM → database_mask
     * - Campos checkbox/switch: bool → '1'/'0'
     * - Demais: passthrough
     *
     * Requer <mad-form-token /> no template para que o schema chegue em POST.
     */
    /**
     * Retorna os dados transformados como objeto (padrão legado).
     * Resultado é cacheado — chamadas múltiplas não re-transformam.
     *
     * @return object stdClass com propriedades do formulário
     */
    /**
     * Retorna fields brutos sem aplicar schema filter.
     *
     * Use em contextos onde a request tem multiplos `<mad-form>` (ex:
     * MadDashboard com varios filtros em popovers) — o $_REQUEST['__mad_form']
     * so contem o token do ultimo form renderizado, e getData() filtraria
     * incorretamente os fields registrados em outros forms.
     */
    public function getDataRaw(): object
    {
        $this->_readAllNow = true;
        $this->_verifyBrowserChoices();

        // Mesma leitura tolerante do getData(): campo declarado e ausente lê
        // null (ver MadFormData). Os valores continuam crus.
        return MadFormData::make($this->fields, array_keys(MadFormRegistry::fromRequest()));
    }

    /**
     * O objeto devolvido é um {@see MadFormData}: campo DECLARADO no
     * formulário que não veio no POST (rádio sem opção, campo desabilitado,
     * primeiro render da página) lê `null` — como o `TForm::getData()` do
     * Adianti 4.0 —, mas só na leitura: `(array) $data`, `foreach`,
     * `fillRecord()`/`save()` continuam vendo apenas o que chegou, então nada
     * passa a gravar NULL em coluna que o usuário não tocou.
     */
    public function getData(string $tokenField = '__mad_form'): object
    {
        $this->_readAllNow = true;

        return $this->_data($tokenField);
    }

    /** As fórmulas com função de data já foram refeitas nesta requisição (fórum #440). */
    private bool $_dateFormulasDone = false;

    /**
     * Fórum #440 — funções de data no `compute` e no `fill-value`, refeitas no
     * SERVIDOR ao salvar, com a mesma conta do navegador ({@see DateFormula}).
     *
     * A fórmula vem do estado cifrado da tela (o Blade a anunciou; o navegador
     * nunca manda fórmula) e os valores são os enviados:
     * - campo calculado (`compute`): o valor é refeito sempre — o que fica
     *   gravado é a conta, não o que o navegador mandou;
     * - "Preencher valor quando": com a regra valendo (WhenCondition) e o campo
     *   enviado VAZIO, o campo recebe o valor. O que veio preenchido não é
     *   trocado (como no navegador sem `fill-overwrite`, e o usuário pode ter
     *   corrigido o valor depois).
     * Expressão que o servidor não sabe avaliar fica com o valor enviado. Campo
     * que não veio no POST não é tocado. Tela sem função de data: nada muda.
     */
    private function _applyDateFormulas(string $tokenField = '__mad_form'): void
    {
        // Valor da sessão no "Preencher valor quando" (fórum #468): antes, para
        // a regra das contas de data já ler o valor decidido.
        $this->_applySessionFills($tokenField);
        if ($this->_dateFormulasDone) {
            return;
        }
        // Leitura só do token (sem o fromRequest, que restaura os registros
        // dos detalhes de quebra): a validação pode rodar antes do getData().
        $token = $_REQUEST[$tokenField] ?? '';
        $schema = is_string($token) && $token !== '' ? MadFormRegistry::decode($token) : [];
        if ($schema === []) {
            return;
        }
        $this->_dateFormulasDone = true;

        $masks = [];
        $targets = [];
        foreach ($schema as $name => $props) {
            if (!is_array($props)) {
                continue;
            }
            $type = (string) ($props['type'] ?? '');
            if ($type === 'date' || $type === 'datetime') {
                $masks[(string) $name] = (string) ($props['display_mask'] ?? '')
                    ?: ($type === 'datetime' ? \Mad\Support\DateMask::datetime() : \Mad\Support\DateMask::date());
            }
            if (is_array($props['formula'] ?? null)) {
                $targets[(string) $name] = $props;
            }
        }
        if ($targets === []) {
            return;
        }

        $values = $this->fields;
        $changed = false;
        foreach ($targets as $name => $props) {
            if (!array_key_exists($name, $this->fields) || !(is_scalar($this->fields[$name]) || $this->fields[$name] === null)) {
                continue;
            }
            $f = $props['formula'];
            // `{combo->campo}`: o campo do registro escolhido no combo da tela (fórum #440).
            $combos = is_array($f['combos'] ?? null) ? $f['combos'] : [];
            if (isset($f['compute'])) {
                $expr = (string) $f['compute'];
                $r = DateFormula::evaluate($expr, $values + ComboFieldRef::valuesFor($expr, $values, $combos), $masks, true);
                $posted = $r === null ? null : DateFormula::posted($r, $props, false);
            } elseif (isset($f['fillWhen'], $f['fillValue'])) {
                if (trim((string) $this->fields[$name]) !== ''
                    || WhenCondition::evaluate((string) $f['fillWhen'], $values) !== true) {
                    continue;
                }
                $expr = (string) $f['fillValue'];
                $r = DateFormula::evaluate($expr, $values + ComboFieldRef::valuesFor($expr, $values, $combos), $masks);
                $posted = $r === null ? null : DateFormula::posted($r, $props, true);
            } else {
                continue;
            }
            if ($posted === null || $posted === (string) $this->fields[$name]) {
                continue;
            }
            $this->fields[$name] = $posted;
            $values[$name] = $posted;
            $changed = true;
        }
        if ($changed) {
            $this->_dataCache = null;
        }
    }

    /** O valor da sessão do "Preencher valor quando" já foi decidido nesta requisição (fórum #468). */
    private bool $_sessionFillsDone = false;

    /**
     * Fórum #468 — o campo `$name` preenche, quando a regra passa a valer, com
     * um valor da SESSÃO do usuário logado (`fill-value="session('userid')"`).
     * Vai no estado cifrado do formulário: o Salvar decide o valor no servidor
     * mesmo que o navegador não mande o token da tela.
     *
     * @internal chamado pelo Blade compilado (MadFormRegistry::formula)
     *
     * @param array{fillWhen?: string, fillSession?: string, fillOverwrite?: bool} $meta
     */
    public function declareSessionFill(string $name, array $meta): void
    {
        $meta = self::_sessionFillMeta($meta);
        if ($name === '' || $meta === null || $this->_openedBefore || $this->_editorScope !== null) {
            return;
        }
        $this->_openDeclared();
        $this->_known[self::DECLARED]['sf'][$name] = $meta;
    }

    /**
     * Fórum #468 — os campos do editor do `<mad-detail-form>` `$name` que
     * preenchem com um valor da sessão, e — no render que carregou o registro
     * (`fill($registro)` nesta requisição) — como cada linha estava: a base
     * contra a qual o Salvar confere o que volta. No redesenho depois de uma
     * ação as linhas são as que o navegador mandou, e a base fica a de antes.
     *
     * @internal chamado pela view do detail-form
     *
     * @param array<string, array<string, mixed>> $fills campo do editor => fórmula
     * @param array<int|string, mixed>            $rows  as linhas desenhadas
     */
    public function declareDetailSessionFills(string $name, array $fills, array $rows): void
    {
        if ($name === '' || $this->_openedBefore) {
            return;
        }
        $metas = [];
        foreach ($fills as $field => $meta) {
            if (is_array($meta) && ($m = self::_sessionFillMeta($meta)) !== null) {
                $metas[(string) $field] = $m;
            }
        }
        if ($metas === []) {
            return;
        }
        $this->_openDeclared();
        $entry = is_array($this->_known[self::DECLARED]['sd'][$name] ?? null) ? $this->_known[self::DECLARED]['sd'][$name] : [];
        $entry['f'] = $metas;
        if ($this->_sourceRecord !== null) {
            $cols = array_keys($metas);
            foreach ($metas as $m) {
                array_push($cols, ...SessionFill::ruleFields($m['fillWhen']));
            }
            $cols = array_values(array_unique($cols));
            $pk   = $this->_detailRowKey($name);
            $base = [];
            foreach ($rows as $row) {
                $row = is_object($row) ? (array) $row : $row;
                $key = is_array($row) ? ($row[$pk] ?? null) : null;
                if (!is_scalar($key) || (string) $key === '') {
                    continue;
                }
                foreach ($cols as $col) {
                    if (array_key_exists($col, $row)) {
                        $base[(string) $key][$col] = self::_fingerprint($row[$col]);
                    }
                }
            }
            $entry['b'] = $base;
        }
        $this->_known[self::DECLARED]['sd'][$name] = $entry;
    }

    /** @return array{fillWhen: string, fillSession: string, fillOverwrite: bool}|null */
    private static function _sessionFillMeta(array $meta): ?array
    {
        $when = trim((string) ($meta['fillWhen'] ?? ''));
        $key  = (string) ($meta['fillSession'] ?? '');
        if ($when === '' || $key === '') {
            return null;
        }

        return ['fillWhen' => $when, 'fillSession' => $key, 'fillOverwrite' => !empty($meta['fillOverwrite'])];
    }

    /** Chave das linhas do detalhe `$name` (a do Model dele, ou `id`). */
    private function _detailRowKey(string $name): string
    {
        $pk = $this->_known[self::DECLARED]['d'][$name]['pk'] ?? null;

        return is_string($pk) && $pk !== '' ? $pk : 'id';
    }

    /**
     * Fórum #468 — "Preencher valor quando" com um valor da SESSÃO: o Salvar
     * decide o valor no servidor ({@see SessionFill::decide()}). O que o
     * navegador mandou no campo não conta: com a regra valendo, grava o valor
     * da sessão de quem salva, ou mantém o que o registro tinha quando a tela
     * abriu (voltou igual e o preenchimento não o trocaria). Regra sem valer:
     * o campo fica como veio. Campo que não veio no POST não é tocado.
     *
     * Os campos vêm do estado cifrado do formulário (e, numa tela aberta antes
     * desta versão, do token da tela) — nunca do navegador.
     */
    private function _applySessionFills(string $tokenField = '__mad_form'): void
    {
        // Ação do editor de um detail-form em escopo: os campos do editor estão
        // por cima dos da tela — não são os valores do registro principal.
        if ($this->_sessionFillsDone || $this->_detailScope !== null) {
            return;
        }
        $this->_sessionFillsDone = true;

        $fills = [];
        foreach ((array) ($this->_known[self::DECLARED]['sf'] ?? []) as $name => $meta) {
            if (is_array($meta) && ($m = self::_sessionFillMeta($meta)) !== null) {
                $fills[(string) $name] = $m;
            }
        }
        $token  = $_REQUEST[$tokenField] ?? '';
        $schema = is_string($token) && $token !== '' ? MadFormRegistry::decode($token) : [];
        foreach ($schema as $name => $props) {
            $f = is_array($props) ? ($props['formula'] ?? null) : null;
            if (is_array($f) && !isset($fills[(string) $name]) && ($m = self::_sessionFillMeta($f)) !== null) {
                $fills[(string) $name] = $m;
            }
        }
        if ($fills === []) {
            return;
        }

        $values  = $this->fields;
        $changed = false;
        foreach ($fills as $name => $f) {
            if (!array_key_exists($name, $this->fields) || !(is_scalar($this->fields[$name]) || $this->fields[$name] === null)) {
                continue;
            }
            $cur      = $this->fields[$name];
            $asOpened = $cur !== null && (string) $cur !== '' && $this->_sameAsLoaded($name, $cur);
            $value    = SessionFill::decide($f, $cur, $values, $asOpened, $asOpened && $this->_ruleAsLoaded($f['fillWhen']));
            if ($value === null || $value === (string) ($cur ?? '')) {
                continue;
            }
            $this->fields[$name] = $value;
            $values[$name]       = $value;
            $changed             = true;
        }
        if ($changed) {
            $this->_dataCache = null;
        }
    }

    /**
     * O valor `$value` do campo `$name` é o que o `fill($registro)` trouxe do
     * banco — e o Salvar é desse registro (a chave que a tela manda é a dele).
     */
    private function _sameAsLoaded(string $name, mixed $value): bool
    {
        $print = $this->_known[self::LOADED]['k'][$name] ?? null;
        if (!is_string($print)) {
            return false;
        }
        $ref = (string) ($this->_known[self::LOADED]['p'] ?? '');
        $pos = strrpos($ref, '#');
        $id  = $this->fields['id'] ?? null;
        if ($pos !== false && is_scalar($id) && (string) $id !== '' && (string) $id !== substr($ref, $pos + 1)) {
            return false;
        }

        return self::_matchesPrint($print, $value);
    }

    /** Os campos que a regra lê voltaram todos como o registro estava ao abrir (a regra não PASSOU a valer). */
    private function _ruleAsLoaded(string $when): bool
    {
        foreach (SessionFill::ruleFields($when) as $field) {
            if (!array_key_exists($field, $this->fields) || !$this->_sameAsLoaded($field, $this->fields[$field])) {
                return false;
            }
        }

        return true;
    }

    /**
     * O valor que voltou do navegador (texto) é o da impressão digital
     * `$print`, anotada com o tipo do banco (5, '5', null, true).
     */
    private static function _matchesPrint(mixed $print, mixed $value): bool
    {
        if (!is_string($print) || !(is_scalar($value) || $value === null)) {
            return false;
        }
        $s     = $value === null ? '' : (string) $value;
        $forms = [$value, $s];
        if ($s === '') {
            $forms[] = null;
        }
        if (preg_match('/^-?\d{1,18}$/', $s)) {
            $forms[] = (int) $s;
        }
        if ($s === '1' || $s === '0') {
            $forms[] = $s === '1';
        }
        foreach ($forms as $form) {
            if (self::_fingerprint($form) === $print) {
                return true;
            }
        }

        return false;
    }

    /**
     * Fórum #468 — o valor da sessão nas LINHAS de um `<mad-detail-form>`,
     * como no formulário ({@see _applySessionFills()}): a base de cada linha é
     * como ela estava quando a tela abriu ({@see declareDetailSessionFills()});
     * linha nova (ou carregada depois, por uma ação) não tem base.
     *
     * @param array<int|string, mixed> $rows
     * @return array<int|string, mixed>
     */
    private function _rowsWithSessionFills(string $name, array $rows): array
    {
        $entry = is_array($this->_known[self::DECLARED]['sd'][$name] ?? null) ? $this->_known[self::DECLARED]['sd'][$name] : [];
        $fills = [];
        foreach ((array) ($entry['f'] ?? []) as $field => $meta) {
            if (is_array($meta) && ($m = self::_sessionFillMeta($meta)) !== null) {
                $fills[(string) $field] = $m;
            }
        }
        $cfg = MadFormRegistry::detailFormulas($name);
        foreach ((is_array($cfg['t'] ?? null) ? $cfg['t'] : []) as $field => $props) {
            $f = is_array($props) ? ($props['formula'] ?? null) : null;
            if (is_array($f) && !isset($fills[(string) $field]) && ($m = self::_sessionFillMeta($f)) !== null) {
                $fills[(string) $field] = $m;
            }
        }
        if ($fills === [] || $rows === []) {
            return $rows;
        }

        $base  = is_array($entry['b'] ?? null) ? $entry['b'] : [];
        $pk    = $this->_detailRowKey($name);
        $outer = array_filter($this->fields, static fn ($v) => is_scalar($v) || $v === null);
        foreach ($rows as $i => $row) {
            if (!is_array($row)) {
                continue;
            }
            $key     = $row[$pk] ?? null;
            $rowBase = is_scalar($key) && (string) $key !== '' && is_array($base[(string) $key] ?? null) ? $base[(string) $key] : null;
            $values  = $row + $outer;
            foreach ($fills as $field => $f) {
                if (!array_key_exists($field, $row) || !(is_scalar($row[$field]) || $row[$field] === null)) {
                    continue;
                }
                $cur      = $row[$field];
                $asOpened = $rowBase !== null && $cur !== null && (string) $cur !== ''
                    && self::_matchesPrint($rowBase[$field] ?? null, $cur);
                $ruleAs = $asOpened;
                foreach ($asOpened ? SessionFill::ruleFields($f['fillWhen']) : [] as $used) {
                    $same = array_key_exists($used, $row)
                        ? self::_matchesPrint($rowBase[$used] ?? null, $row[$used])
                        : array_key_exists($used, $this->fields) && $this->_sameAsLoaded($used, $this->fields[$used]);
                    if (!$same) {
                        $ruleAs = false;
                        break;
                    }
                }
                $value = SessionFill::decide($f, $cur, $values, $asOpened, $ruleAs);
                if ($value === null || $value === (string) ($cur ?? '')) {
                    continue;
                }
                $rows[$i][$field] = $value;
                $values[$field]   = $value;
            }
        }

        return $rows;
    }

    /** O {@see getData()} sem contar como leitura da tela — o que o próprio formulário lê para gravar. */
    private function _data(string $tokenField = '__mad_form'): object
    {
        // Escolha do navegador fora da lista do campo não chega ao código (fw#531).
        $this->_verifyBrowserChoices();
        // Funções de data refeitas no servidor (fórum #440).
        $this->_applyDateFormulas($tokenField);

        if ($this->_dataCache !== null) {
            return $this->_dataCache;
        }

        $schema = MadFormRegistry::fromRequest($tokenField);

        // Se não há schema (form-token ausente ou fora de ordem), retorna fields
        // brutos. É o GET inicial: os campos declarados vêm do registry do
        // render corrente, consultado na leitura pelo MadFormData.
        if (empty($schema)) {
            // Data digitada num campo que a tela anotou (cortina cujo botão
            // não posta token nenhum): mesmo formato do get() (fw#463).
            $this->_dataCache = MadFormData::make($this->_withDbDates($this->_withoutDenied($this->fields)));
            return $this->_dataCache;
        }

        $result = [];
        foreach ($schema as $name => $props) {
            if (!array_key_exists($name, $this->fields)) {
                continue;
            }
            $result[$name] = MadFormRegistry::transformField($this->fields[$name], $props, $this->fields);
        }

        // Inclui dados de field-lists (arrays não presentes no schema do form)
        // E scalars setados via form->set() que nao tem entry no schema (ex:
        // applyFilterFromLabel em dashboards seta props sem passar pelo input).
        foreach ($this->fields as $name => $value) {
            // array_key_exists, NÃO isset: campo do schema que já transformou
            // para null (date/datetime/time vazios) tem isset() false e seria
            // sobrescrito aqui pelo '' cru — desfazendo a coerção pra NULL.
            if (!array_key_exists($name, $result)) {
                // Rows de field-list passam pelo mesmo transform do
                // getFieldList() — senão $data->itens sairia mascarado enquanto
                // o auto-save grava cru, e as duas leituras discordariam.
                $result[$name] = is_array($value)
                    ? MadFormRegistry::transformFieldListRows($name, $this->_rowsWithFormulas($name, $value))
                    : $value;
                // Campo de data que o token postado não descreve (é de outro
                // formulário da tela): converte pelo que a tela anotou.
                if (is_string($value)) {
                    $result[$name] = $this->_withDbDates([$name => $value])[$name];
                }
            }
        }

        // "Visível para" (fórum #346): nem o token postado (que pode ser de
        // outra tela) nem um set() traz de volta o campo que o usuário não vê.
        $result = $this->_withoutDenied($result);

        $this->_dataCache = MadFormData::make($result, array_keys($schema));
        return $this->_dataCache;
    }

    /**
     * Popula um model Eloquent (ou qualquer objeto) com os dados transformados do formulário.
     * Usa fromArray() quando o objeto expõe (whitelist própria do objeto); senão seta propriedade a propriedade.
     * Campos do tipo array (field-lists/detail-forms) são ignorados.
     *
     *   $this->form->fillRecord($pedido);
     *   $pedido->save();
     *
     * A coluna que a tela não tem e que continua com o valor que veio no
     * `fill($registro)` não é atribuída ao mesmo registro: o que está no banco
     * agora pode ter sido gravado por outra tela — ver _untouchedLoaded() e,
     * para o comportamento anterior, rewriteLoaded().
     *
     * O campo da tela com valor digitado que NÃO é coluna do registro não some
     * calado: o campo gerado pela plataforma recusa o Salvar (mensagem no
     * campo) e o campo sem uso na tela é avisado na resposta. Campo só de tela
     * se declara com `screen-only` na tag ou screenOnly() — ver
     * _fieldsWithoutColumn().
     *
     * @return object O próprio record (para encadeamento)
     *
     * @throws MadValidationException campo gerado para uma coluna que não existe mais, com valor digitado
     */
    public function fillRecord(object $record): object
    {
        // Editor de um detail-form em escopo (`mad_df_scope`): os campos do
        // editor estão por cima dos do formulário só para a ação ler a linha em
        // edição. O registro principal é preenchido com os valores DELE — um
        // campo do editor com o nome de uma coluna do registro (o `status` do
        // item × o `status` do pedido) não é valor do registro.
        if ($this->_detailScope !== null) {
            return $this->_withMasterFields(fn () => $this->fillRecord($record));
        }

        $data = $this->_data();

        // Data que não existe (31/02/2026) não é gravada como outra: erro no
        // campo, antes de tocar o registro.
        $this->_rejectNonexistentDates();

        if (!$this->_saving) {
            $this->_baseUpdates = [];
        }
        $this->_selectionChecked = [];

        // Remove campos storage="db" do data antes do fromArray
        // (esses campos são tratados pelo _afterStore via prepared statement)
        $schema = MadFormRegistry::fromRequest();
        $this->_saveSchema = is_array($schema) ? $schema : [];
        $dataArray = (array) $data;
        // O mesmo pelo que a TELA declarou (estado cifrado), sem depender do
        // formulário recebido. O marcador e o caminho da cópia de trabalho não
        // são valor de coluna, em campo nenhum.
        foreach ($dataArray as $fieldName => $value) {
            if (isset($this->_known[self::DB_FILES][$fieldName]) || \Mad\Service\MadDbFile::isPointer($value)) {
                unset($dataArray[$fieldName]);
            }
        }
        /** @var array<string, array{s?: string, l?: string}> $columnSelections */
        $columnSelections = array_filter((array) ($this->_known[self::DECLARED]['c'] ?? []), 'is_array');
        if (!empty($schema)) {
            foreach ($schema as $fieldName => $props) {
                $t = $props['type'] ?? '';
                // Upload Múltiplo por vírgula: quem grava a coluna é o
                // _processMultiFileUpload(), a partir do que está nela AGORA.
                // O valor que o formulário guarda para o campo é o de quando a
                // tela abriu (o <input type="file"> não posta valor): gravá-lo
                // aqui punha a coluna de volta naquele ponto — a aba que ficou
                // aberta tirava o arquivo que outra aba anexou e devolvia o que
                // outra aba removeu.
                if ($t === 'multi-file' && ($props['storage'] ?? '') === 'disk' && ($props['mode'] ?? 'comma') === 'comma') {
                    unset($dataArray[$fieldName]);
                }
                // Arquivo único no disco: idem. Enquanto o valor do formulário
                // é o que a tela recebeu ao abrir, a coluna fica como está (a
                // remoção e a troca são do _processFileUploads). O caminho que
                // o CÓDIGO da tela põe no campo continua sendo gravado.
                if ($t === 'file' && ($props['storage'] ?? '') === 'disk'
                    && array_key_exists($fieldName, $dataArray)
                    && $this->_fileValueUntouched($record, (string) $fieldName, $dataArray[$fieldName])) {
                    unset($dataArray[$fieldName]);
                    $nameColumn = (string) ($props['nameColumn'] ?? '');
                    if ($nameColumn !== '' && !isset($schema[$nameColumn])) {
                        unset($dataArray[$nameColumn]);
                    }
                }
                if (($t === 'file' || $t === 'image') && ($props['storage'] ?? '') === 'db') {
                    unset($dataArray[$fieldName]);
                }
                // image com storage=disk: remove base64 do fromArray (será salvo como arquivo)
                if ($t === 'image' && ($props['storage'] ?? '')) {
                    unset($dataArray[$fieldName]);
                }
                // Multi-select table mode: IDs vão na pivot, não na tabela pai.
                // Multi-select manual mode: dev persiste manualmente no controller.
                if (in_array(($props['mode'] ?? ''), ['table', 'manual'], true)) {
                    unset($dataArray[$fieldName]);
                }
                // HTML editor: sanitiza output do editor antes de persistir.
                // Defesa contra Stored XSS — render via {!! !!} so e seguro
                // se o conteudo passou por whitelist de tags/atributos.
                if ($t === self::HTML_EDITOR && isset($dataArray[$fieldName]) && is_string($dataArray[$fieldName])) {
                    $dataArray[$fieldName] = \Mad\Util\MadHtmlSanitizer::sanitize($dataArray[$fieldName]);
                }
                // Seleção múltipla gravada na própria coluna: só sai da coluna
                // o item que a tela mostrou marcado e o usuário desmarcou. O
                // campo que a tela anotou no estado é mesclado logo abaixo.
                if (array_key_exists($fieldName, $dataArray) && self::_isColumnSelection((string) $t, $props)
                    && !isset($columnSelections[$fieldName])) {
                    $this->_mergeColumnSelection($record, (string) $fieldName, $props, $dataArray);
                }
            }
        }

        // Seleção múltipla por vírgula pelo que a TELA declarou (estado
        // cifrado), e não só pelo formulário recebido: sem ele (ou com o de
        // outra tela) o laço acima não reconhece o campo, e a coluna recebia o
        // valor como veio — os itens que a tela não mostra saíam. Vale também
        // para o campo que não vem neste request (marcado numa ação anterior,
        // ou desabilitado na tela).
        foreach ($columnSelections as $fieldName => $declared) {
            if (array_key_exists($fieldName, $dataArray)) {
                $this->_mergeColumnSelection($record, (string) $fieldName, [
                    'separator' => (string) ($declared['s'] ?? ''),
                    'label'     => (string) ($declared['l'] ?? ''),
                ], $dataArray, true);
            }
        }

        // Editor HTML pelo que a TELA declarou (estado cifrado), e não só pelo
        // token acima: o token é o navegador quem devolve, e sem ele o laço
        // nem roda. O valor já foi limpo ao chegar (cleanFromBrowser); aqui é
        // a última barreira antes do banco — pega também o que o código pôs no
        // campo com `set()`.
        foreach ((array) ($this->_known[self::DECLARED]['z'] ?? []) as $htmlField => $_) {
            if (isset($dataArray[$htmlField]) && is_string($dataArray[$htmlField])
                && (($schema[$htmlField]['type'] ?? '') !== self::HTML_EDITOR)) {
                $dataArray[$htmlField] = \Mad\Util\MadHtmlSanitizer::sanitize($dataArray[$htmlField]);
            }
        }

        // Coluna que a tela não tem, com o valor que veio do registro ao abrir:
        // não é regravada (outra tela, outra pessoa ou outro processo pode tê-la
        // mudado nesse meio tempo).
        foreach ($this->_untouchedLoaded($record, is_array($schema) ? $schema : []) as $untouched) {
            unset($dataArray[$untouched]);
        }

        // Campo com caminho de relação (`divisao->subgrupo_id`, o combo de
        // filtro da cascata): é da tela, não coluna do registro. Ia para o
        // fill() e o Eloquent o lia como coluna JSON — `update produto set
        // divisao = {...}` e o Salvar quebrava (fórum #217).
        if ($record instanceof \Illuminate\Database\Eloquent\Model) {
            foreach (array_keys($dataArray) as $pathField) {
                if (self::_isRelationPathField($record, (string) $pathField)) {
                    unset($dataArray[$pathField]);
                }
            }
        }

        // Chave, colunas de controle e empresa: o formulário não as atribui a
        // partir da tela, nem quando alguém as declara como campo.
        $screenGuarded = [];
        if ($record instanceof \Illuminate\Database\Eloquent\Model) {
            $offered       = $dataArray;
            $dataArray     = $this->_withoutScreenGuarded($record, $dataArray);
            $screenGuarded = array_diff_key($offered, $dataArray);
        }

        // Seleção múltipla sobre tabela gravada na própria coluna: a marca que
        // vai ENTRAR na coluna tem de ser de um item que quem salva enxerga.
        $this->_guardColumnSelections($record, $dataArray);

        if ($record instanceof \Illuminate\Database\Eloquent\Model) {
            // Eloquent puro: fill() honra $fillable — campos do form que não são
            // coluna (ex: checklists) são descartados em vez de virar INSERT inválido.
            // O que o usuário digitou num campo que não é coluna não some calado:
            // ver _fieldsWithoutColumn().
            $scalars = array_filter($dataArray, fn ($v) => !is_array($v));
            $this->_fieldsWithoutColumn($record, $scalars, is_array($schema) ? $schema : []);
            // Coluna que existe e que o registro não aceita da tela: só no fim
            // da ação se sabe se o código gravou nela (ver _noteGuardedTyped).
            $this->_noteGuardedTyped($record, $scalars, $screenGuarded, is_array($schema) ? $schema : []);
            $record->fill($this->_numericEmptyNotNull($record, $this->_emptyToNull($record, $scalars, $schema), $schema));
        } else {
            foreach ($dataArray as $key => $value) {
                if (!is_array($value)) {
                    $record->$key = $value;
                }
            }
        }

        // Processa uploads automaticamente baseado no schema
        $this->_processFileUploads($record);

        // Chamado direto (o código da tela grava o registro depois): não há como
        // saber aqui se a gravação vai dar certo — ver _applyBaseUpdates().
        if (!$this->_saving) {
            $this->_applyBaseUpdates($record, false);
        }

        return $record;
    }

    // ── Colunas que a tela NÃO tem ────────────────────────────────────────────
    //
    // O `fill($registro)` põe no formulário TODAS as colunas do registro, e o
    // formulário as devolve no `getData()` — é assim que o código da tela lê,
    // num On Change ou no Salvar, uma coluna que não tem campo. Mas o Salvar
    // também as gravava de volta: se entre abrir e salvar outra aba, outra
    // pessoa ou outro processo (job, API, um botão da listagem) mudasse o
    // status, o saldo ou a data de aprovação, quem só editou outro campo
    // devolvia o valor antigo, em silêncio.
    //
    // A regra: o Salvar grava (a) as colunas que a tela TEM — campo do
    // formulário, visível, oculto, somente leitura ou desabilitado — e (b) o
    // que o CÓDIGO atribuiu: `set()`, os extras do `fill()`, um `fill([...])`,
    // um valor diferente escrito em `$form->fields`, o que foi atribuído no
    // próprio registro e os extras do `save()`. O que não é (a) nem (b) e
    // continua igual ao que veio do registro não é regravado.

    /**
     * Identidade do registro que JÁ existe no banco (tabela#chave) — null para
     * o registro novo e para o que não é Model.
     */
    private static function _recordRef(object $record): ?string
    {
        $key = self::_existingKey($record);

        return $key === null ? null : $record->getTable() . '#' . $key;
    }

    /**
     * Impressão digital de um valor do formulário. Calculada sobre o valor
     * como ele volta do estado da tela (JSON), para ser a mesma antes e depois
     * de uma requisição.
     */
    private static function _fingerprint(mixed $value): string
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR;
        if (!is_scalar($value) && $value !== null) {
            $value = json_decode((string) json_encode($value, $flags), true);
        }

        return substr(md5((string) json_encode($value, $flags)), 0, 10);
    }

    /**
     * Colunas que este Salvar NÃO grava em `$record`: vieram dele no `fill()`,
     * a tela não tem campo para elas e o valor continua o de quando a tela
     * abriu.
     *
     * Só vale para o MESMO registro que foi carregado. Registro novo (cadastro,
     * "duplicar"), outro registro e formulário sem a anotação (tela aberta
     * antes desta versão, `fill()` com array) gravam tudo, como sempre.
     *
     * "A tela tem" = o campo que a tela DECLAROU (ver declares()): as tags
     * `<mad-*>` do formulário, o campo escrito à mão que o servidor desenhou
     * ligado ao formulário e o que o código liberou com accept(). O campo do
     * editor de um detail-form é coluna da linha, não do registro. Numa tela
     * aberta antes de o formulário anotar o que declara vale a regra anterior:
     * o campo está no schema do formulário OU o navegador o mandou nesta
     * requisição.
     *
     * A coluna cujo valor mudou deixa de ser "o que veio do registro": passa a
     * ser valor do código, e é gravada deste Salvar em diante.
     *
     * @param  array<string,mixed> $schema
     * @return list<string>
     */
    private function _untouchedLoaded(object $record, array $schema): array
    {
        $ref    = self::_recordRef($record);
        $loaded = $ref !== null ? $this->_knownFor(self::LOADED, $ref) : null;
        if (!$loaded) {
            return [];
        }

        $declared = $this->declares() ? (array) ($this->_known[self::DECLARED]['k'] ?? []) : null;
        $posted   = $_POST['mad_model'] ?? null;
        $posted   = is_array($posted) ? $posted : [];
        $editor   = MadFormRegistry::detailEditorFields();

        $untouched = [];
        foreach ($loaded as $name => $print) {
            $name = (string) $name;
            // "Visível para" negado: a coluna fica com o valor do banco, valha o
            // que valer o token (`$schema` vem do navegador).
            if ($this->isDenied($name) || $this->isReadonlyFor($name)) {
                $untouched[] = $name;
                continue;
            }
            // O schema (token) continua valendo para o campo `<mad-*>` desenhado
            // fora do render da tela; o que o navegador MANDOU só conta na tela
            // de antes — hoje o que ele manda sem a tela ter já foi recusado.
            $onScreen = (array_key_exists($name, $schema) && !isset($editor[$name]))
                || ($declared !== null ? isset($declared[$name]) : array_key_exists($name, $posted));
            if ($onScreen) {
                continue;
            }
            if (!array_key_exists($name, $this->fields)) {
                continue;
            }
            if (self::_fingerprint($this->fields[$name]) !== $print) {
                unset($this->_known[self::LOADED]['k'][$name]);
                continue;
            }
            $untouched[] = $name;
        }

        return $untouched;
    }

    /**
     * Volta a gravar, no Salvar, o que o formulário carregou do registro e a
     * tela não mostra — como era antes de o Salvar deixar de regravar a coluna
     * em que ninguém mexeu.
     *
     * Por padrão a coluna que a tela não tem só é gravada quando o código a
     * atribui. Use quando a tela PRECISA devolver ao registro os valores de
     * quando ela abriu (restaurar uma versão, desfazer o que mudou enquanto a
     * tela estava aberta):
     *
     *   $this->form->rewriteLoaded();                    // tudo o que foi carregado
     *   $this->form->rewriteLoaded('status', 'saldo');   // só estas colunas
     *   $this->form->save($pedido);
     *
     * Chame depois do `fill($registro)` (um `fill()` novo refaz a anotação).
     * Para UMA coluna com valor novo não precisa: `set('status', 'x')` já grava.
     */
    public function rewriteLoaded(string ...$fields): void
    {
        if ($fields === []) {
            unset($this->_known[self::LOADED]);

            return;
        }
        foreach ($fields as $field) {
            unset($this->_known[self::LOADED]['k'][$field]);
        }
    }

    // ── Valores que NÃO vêm de um registro (configuração chave-valor) ─────────
    //
    // A tela de configuração junta num formulário só VÁRIAS linhas de uma
    // tabela chave-valor (preferências, parâmetros). Não há `fill($registro)`
    // nem `save($registro)`: o Salvar da tela percorre o formulário e grava
    // linha a linha — todas, com o valor que o formulário tinha, que é o de
    // quando a tela abriu. Com a tela aberta em dois lugares, quem salvava por
    // último desfazia o que o outro tinha gravado, em qualquer campo.
    //
    // O princípio é o do registro (ver _untouchedLoaded): o formulário guarda,
    // no estado cifrado da tela, a impressão digital do que ela CARREGOU, e o
    // Salvar pergunta o que mudou desde então. A diferença é que aqui todo
    // valor tem campo na tela — então a pergunta é feita valor a valor, e só é
    // gravado o que a pessoa mudou NESTA tela:
    //
    //   // mount(): o que a tela carregou, na forma em que fica gravado
    //   $this->form->valuesLoaded('parametros', $gravados);
    //
    //   // Salvar: do que a tela gravaria agora, só o que mudou nela
    //   foreach ($this->form->valuesChanged('parametros', $aGravar) ?? array_keys($aGravar) as $chave) {
    //       Parametro::updateOrCreate(['id' => $chave], ['valor' => $aGravar[$chave]]);
    //       $this->form->valuesLoaded('parametros', [$chave => $aGravar[$chave]]);
    //   }
    //
    // Compare o que a tela GRAVARIA (depois das conversões dela: interruptor →
    // 'T'/'F', lista → texto), não o que o navegador manda: é a tela que sabe
    // quando dois valores são o mesmo. A mesma pergunta, feita com o que está
    // gravado AGORA, diz o que outra aba ou outra pessoa mudou nesse meio tempo:
    //
    //   $porFora = $this->form->valuesChanged('parametros', $gravadosAgora);

    /** Prefixo reservado, em `$_known`, do que a tela carregou de uma fonte chave-valor (não é nome de campo). */
    private const VALUES = '@values:';

    /**
     * Anota o que a tela carregou de `$source` (ou acabou de gravar nela):
     * chave => valor, na forma em que fica gravado. Chamadas seguidas somam —
     * a chave que não vem continua com a anotação que tinha.
     *
     * Só a impressão digital de cada valor vai para o estado da tela.
     *
     * @param array<int|string, mixed> $values
     */
    public function valuesLoaded(string $source, array $values, ?array $columns = null): void
    {
        if ($source === '') {
            return;
        }

        $name  = self::VALUES . $source;
        $known = $this->_knownFor($name, $source) ?? [];
        foreach ($values as $key => $value) {
            $known[(string) $key] = self::_valuePrint($value);
        }

        $this->_known[$name] = ['p' => $source, 'k' => $known, 'c' => $columns ?? $this->_known[$name]['c'] ?? []];
    }

    /**
     * Chaves de `$values` cujo valor é OUTRO que não o anotado para `$source`
     * (a chave sem anotação conta como mudada).
     *
     * Devolve null quando o formulário não tem anotação nenhuma para a fonte:
     * tela aberta antes desta versão, ou que não chamou valuesLoaded(). Quem
     * chama decide — o comportamento de sempre é gravar tudo.
     *
     * @param  array<int|string, mixed> $values
     * @return list<string>|null
     */
    public function valuesChanged(string $source, array $values): ?array
    {
        $known = $source !== '' ? $this->_knownFor(self::VALUES . $source, $source) : null;
        if ($known === null) {
            return null;
        }

        $changed = [];
        foreach ($values as $key => $value) {
            $key = (string) $key;
            if (($known[$key] ?? null) !== self::_valuePrint($value)) {
                $changed[] = $key;
            }
        }

        return $changed;
    }

    /**
     * Impressão digital de um valor gravado. Numa tabela chave-valor "sem
     * valor" é uma coisa só (null e '' dão a mesma), e o número e o texto do
     * número são o mesmo valor (7 e '7').
     */
    private static function _valuePrint(mixed $value): string
    {
        if ($value === null || is_scalar($value)) {
            $value = (string) $value;
        }

        return self::_fingerprint($value);
    }

    // ── Lista de marcas gravada pelo código da tela (checklist) ──────────────
    //
    // O código da tela lê as ligações do registro (`loadChecklist()`), mostra-as
    // marcadas num checklist e, no Salvar, grava o que volta marcado
    // (`saveChecklist()`). "O que volta marcado" é o que a tela MOSTRAVA mais o
    // que a pessoa mexeu — e a tela mostra as marcas de quando abriu. Com ela
    // aberta em dois lugares, gravar esse conjunto desfazia a marca que o outro
    // tinha feito e devolvia a que ele tinha desmarcado.
    //
    // O formulário guarda, no estado cifrado da tela, as marcas que a lista
    // mostrou; o Salvar compara o que veio com elas e só inclui o que a pessoa
    // marcou NESTA tela e só remove o que ela desmarcou. O que outra aba ou
    // outra pessoa mudou nesse meio tempo fica como está no banco — e quem
    // salva é avisado (warnMarksChanged).

    /** Prefixo reservado, em `$_known`, das marcas que uma lista gravada pelo código da tela mostrou (não é nome de campo). */
    private const MARKS = '@marks:';

    /** Quantos itens o aviso das marcas cita pelo nome antes de resumir ("e mais 3"). */
    private const MARKS_NAMED = 5;

    /**
     * Valor, nas marcas de uma lista (`k`), do item que o código da tela leu
     * como ligação e o checklist NÃO desenhou: a lista da tela não oferece o
     * item (filtro, consulta própria, cadastro que quem edita não enxerga).
     * Não volta marcado no Salvar, e ninguém o desmarcou (ver checklistDrawn).
     */
    private const MARK_NOT_DRAWN = 'n';

    /** Prefixo reservado, em `$_known`, das linhas que uma recarga entregou sem nenhum campo (ver _noteBareRows). */
    private const BARE_ROWS = '@bare:';

    /** HTML que pode ter, ou montar no navegador, um campo que o servidor não vê. */
    private const MAY_HOLD_FIELD = '/<(?:input|select|textarea|template|script|iframe|[a-z]+-[\w-]+)\b|[\s"\'](?:name|x-(?:model|html|data|init)[\w.:-]*)\s*=|contenteditable|mad-component|(?:wire|mad):|mad-model/i';

    /** Nome reservado, em `$_known[DECLARED]`, dos checklists que a tela desenhou fora do `mode="table"` (ver checklistDrawn). */
    private const DRAWN_CHECKLISTS = 'cl';

    /**
     * O código da tela leu do banco as marcas de `$list` para este pai, para
     * mostrá-las. Passam a valer como "o que a tela mostra" quando o HTML for
     * entregue (renderDelivered): a ação que relê as marcas sem redesenhar a
     * tela não troca a base — a tela continua mostrando o que mostrava.
     *
     * @internal chamado por MadChecklistTrait::loadChecklist()
     *
     * @param list<int|string> $items itens marcados
     */
    public function marksLoaded(string $list, mixed $parentId, array $items): void
    {
        if ($list === '' || $parentId === null || $parentId === '') {
            return;
        }

        $this->_marksBefore[$list] ??= (string) ($this->_known[self::MARKS . $list]['p'] ?? '');
        $this->_rendering[self::MARKS . $list] = [
            'p' => (string) $parentId,
            'k' => array_fill_keys(self::selectionKeys($items), ''),
        ];
    }

    /**
     * A resposta da ação troca as marcas de um checklist da tela
     * (`MadResponse::reloadChecklist()`): as que o código leu nesta requisição
     * chegam ao navegador sem redesenho, e passam a ser o que a tela mostra.
     *
     * @internal chamado por MadComponent::_noteResponseOps()
     */
    public function marksDelivered(): void
    {
        foreach ($this->_rendering as $name => $entry) {
            if (str_starts_with((string) $name, self::MARKS)) {
                $this->_remember((string) $name, $entry['p'], $entry['k']);
                unset($this->_rendering[$name]);
            }
        }
        foreach ($this->_rowsDelivered as $field => [$items, $key, $list]) {
            $this->_noteBareRows((string) $field, $items, $key, $list);
        }
    }

    /**
     * As linhas do checklist `$field` chegaram ao navegador. A já ligada que
     * foi sem NENHUM campo (o `transform` não a desenhou) não tem o que a
     * pessoa mudar nem o que o Salvar receber: fica anotada, no estado cifrado,
     * para o `saveChecklist()` manter o gravado nas colunas que o `$mapExtra`
     * mostra. Só o que o servidor entregou decide, nunca a falta no POST; na
     * dúvida, não anota. Cada entrega recomeça a anotação. Sem `$reload`
     * (redesenho completo com a lista que já estava), nenhuma linha entra.
     */
    private function _noteBareRows(string $field, array $items, string $key, ?string $list, bool $reload = true): void
    {
        $had = $this->_known[self::BARE_ROWS . $field] ?? ['p' => '', 'l' => '', 'k' => []];
        unset($this->_known[self::BARE_ROWS . $field]); // antes de qualquer saída: a de antes nunca sobra
        $rows = $with = [];
        foreach ($items as $item) {
            $id        = (int) ($item[$key] ?? 0);
            $rows[$id] = '';
            foreach ([$field . '|' . $id, ...array_filter($item, static fn ($v, $k): bool => is_string($v) && str_starts_with((string) $k, '__html_col_'), ARRAY_FILTER_USE_BOTH)] as $cell) {
                if (isset($this->_fieldCells[$cell])) {
                    $with[$id] = true;
                } elseif ($this->unknownField($cell)) {
                    return;
                }
            }
        }
        $known = $this->_known[self::DECLARED] ?? [];
        $drawn = $known[self::DRAWN_CHECKLISTS] ?? [];
        $list  = (string) ($list ?? $drawn[$field]['L'] ?? $had['l']);
        $marks = $this->_known[self::MARKS . $list] ?? ['p' => '', 'k' => []];
        $data  = $this->_known[self::VALUES . 'checklist:' . $list . '#' . $marks['p']] ?? [];
        $lists = array_map(static fn (array $of): string => $of['L'] ?? $list, $drawn + [$field => []]);
        if (isset($known['cr']) || empty($known['ci'][$field]) || empty($data['c']) || array_keys($lists, $list, true) !== [$field]) {
            return; // não dá para saber que lista é esta, que colunas as células mostram ou que campos elas têm
        }
        // A caixa com valor diferente do gravado: a pessoa mudou e não salvou, ou o código pôs.
        $same = ($this->_marksBefore[$list] ?? $marks['p']) === $marks['p'];
        foreach ($reload ? $known['ci'][$field] : [] as $name => $id) {
            $value  = $same || !isset($this->_outsideCells[$name]) ? $this->fields[$name] ?? ($same ? $this->_action['before'][$name] ?? null : null) : null;
            $keys   = self::selectionKeys($value);
            $prints = array_map(self::_valuePrint(...), $keys ? [$value, json_encode($keys), implode(',', $keys)] : ['', '[]']);
            if ($value !== null && (count($data['c']) > 1 || !in_array($data['k'][$id . '|' . key($data['c'])] ?? null, $prints, true))) {
                $with[$id] = true;
            }
        }
        $was  = [$had['p'], $had['l']] === [$marks['p'], $list] ? $had['k'] : [];
        $bare = array_diff_key(array_intersect_key($rows, $reload ? $marks['k'] : $was), $with);
        if ($bare) {
            $this->_known[self::BARE_ROWS . $field] = ['p' => $marks['p'], 'l' => $list, 'k' => $bare, 'c' => $data['c']];
        }
    }

    /**
     * `$html`, que vai para a tela, pode pôr nela um campo que o formulário não
     * sabe de que linha é? Então nenhuma linha fica anotada nesta tela.
     *
     * @internal chamado por MadComponent::_noteResponseOps()
     */
    public function unknownField(string $html): bool
    {
        if (preg_match(self::MAY_HOLD_FIELD, $html) === 0) {
            return false;
        }
        if ($this->_openedBefore) {
            return true; // sem a lista de campos não há linha anotada: a tela segue aceitando tudo (ver accept)
        }
        $this->_openDeclared();
        $this->_known[self::DECLARED]['cr'] = 1;
        $this->_known = array_filter($this->_known, static fn ($k): bool => !str_starts_with((string) $k, self::BARE_ROWS), ARRAY_FILTER_USE_KEY);

        return true;
    }

    /**
     * As linhas de `$list` que a tela mostra sem nenhum campo, para este pai:
     * item => colunas que as células mostram (ver _noteBareRows).
     *
     * @internal usado por MadChecklistTrait::saveChecklist()
     *
     * @return array<int|string,array<string,true>>
     */
    public function bareRows(string $list, mixed $parentId): array
    {
        foreach ($this->_known as $name => $entry) {
            if (str_starts_with((string) $name, self::BARE_ROWS) && $entry['l'] === $list) {
                return array_map(static fn (): array => $entry['c'], $this->_knownFor((string) $name, $parentId) ?? []);
            }
        }

        return [];
    }

    // ── Checklist recarregado por uma ação (fórum #650) ──────────────────────
    //
    // A resposta de uma ação costuma ir sem o HTML da tela: o checklist só muda
    // no navegador se ela levar a recarga dele (op `reload_checklist`). Sem a
    // recarga, a janela aberta com o segundo registro mostrava as marcas do
    // primeiro, e o Salvar as gravava nele.

    /**
     * A ação terminou e a tela vai ser desenhada. `$before` são os campos de
     * antes dela, já com o que o navegador mandou.
     *
     * @internal chamado por MadComponentHandler
     *
     * @param array<string,mixed> $before
     */
    public function actionEnded(array $before, int|string|null $recordBefore, int|string|null $recordNow): void
    {
        $this->_action = [
            'before' => $before,
            'after'  => $this->fields,
            'asked'  => $this->_assignedNow + $this->_choiceSetNow,
            'from'   => (string) $recordBefore,
            'to'     => (string) $recordNow,
        ];
    }

    /**
     * A ação abriu OUTRO registro na tela? O cadastro novo que o Salvar acabou
     * de criar é o mesmo: as marcas da tela são dele.
     */
    private function _openedOtherRecord(string $field): bool
    {
        $now = $this->_action['to'] ?? '';
        if ($now === '') {
            return false;
        }
        $before = $this->_action['from'] !== '' ? $this->_action['from'] : (string) $this->knownParent($field);
        if ($before !== '') {
            return $before !== $now;
        }
        if ($this->_sourceRecord !== null) {
            return empty($this->_sourceRecord->wasRecentlyCreated);
        }

        // Só o registro mudou, sem fill(): sem marca nenhuma na tela, não há o que preservar.
        return self::selectionKeys($this->_action['before'][$field] ?? null) === [];
    }

    /** O código da ação pôs ou mudou as marcas de `$field`? A marca que só a pessoa fez está nos dois lados e não conta. */
    private function _actionSetMarks(string $field): bool
    {
        if (isset($this->_action['asked'][$field])) {
            return true;
        }
        $was = self::selectionKeys($this->_action['before'][$field] ?? null);
        $now = self::selectionKeys($this->_action['after'][$field] ?? null);
        sort($was);
        sort($now);

        return $was !== $now;
    }

    /**
     * Checklist em `mode="table"`: as marcas que o formulário guarda são as que
     * o navegador mandou do registro ANTERIOR. A ação abriu outro e não disse
     * quais são as dele: saem, e o campo lê as ligações do registro aberto,
     * como na abertura da tela.
     *
     * @internal chamado por MadRenderContext::dropMarksOfOtherRecord()
     */
    public function dropMarksOfOtherRecord(string $field): bool
    {
        if ($this->_action === null || $this->_actionSetMarks($field) || !$this->_openedOtherRecord($field)
            || ($this->_sourceRecord !== null && isset($this->_known[self::LOADED]['k'][$field]))) {
            return false;
        }
        unset($this->fields[$field]);
        $this->_dataCache = null;

        return true;
    }

    /**
     * A ação disse, pelo código, que `$field` fica sem marca nenhuma? Em
     * `mode="table"` o campo vazio lê as ligações do banco: aqui não pode.
     *
     * @internal chamado por MadRenderContext::marksClearedByAction()
     */
    public function marksClearedByAction(string $field): bool
    {
        return isset($this->_action['asked'][$field]) && self::selectionKeys($this->_action['after'][$field] ?? null) === [];
    }

    /**
     * O checklist `$field` terminou de montar a tela com estes itens e marcas.
     *
     * @internal chamado por MadRenderContext::checklistContent()
     *
     * @param list<array<string,mixed>> $items
     * @param list<string>              $selected
     */
    public function checklistContent(string $field, array $items, array $selected, string $key, bool $table): void
    {
        $this->_checklistsDrawn[$field] = ['items' => array_values($items), 'selected' => $selected, 'key' => $key, 'table' => $table];
    }

    /**
     * As recargas de checklist que a resposta sem redesenho leva — uma por
     * campo, com os itens e as marcas que o render acabou de desenhar.
     *
     * Quando a ação não mudou as marcas nem abriu outro registro, vai
     * `keep_marks`: a lista troca e as marcas ficam as da pessoa. A que ela fez
     * e ainda não salvou não é desfeita por uma ação que não tocou nela.
     *
     * A recarga que a própria resposta já pede (`reloadChecklist()`) vale no
     * lugar desta e ganha as marcas da ação se não disse quais são — menos
     * quando o código também usou `setItems()`: aí vale a lista do formulário.
     *
     * @internal chamado por MadComponentHandler
     *
     * @param array<string,mixed>        $itemsBefore  listas do formulário antes da ação
     * @param list<array<string,mixed>>  $responseOps  ops da resposta (alteradas aqui)
     * @return list<array<string,mixed>>
     */
    public function checklistReloads(array $itemsBefore, array &$responseOps): array
    {
        if ($this->_action === null) {
            return [];
        }
        $ops = [];
        foreach ($this->_checklistsDrawn as $field => $drawn) {
            $field   = (string) $field;
            $byForm  = isset($this->_choiceSetNow[$field]) || ($itemsBefore[$field] ?? null) !== ($this->items[$field] ?? null);
            $set     = $this->_actionSetMarks($field);
            $other   = $this->_openedOtherRecord($field);
            $asked   = array_keys(array_filter($responseOps, static fn ($op): bool => is_array($op)
                && ($op['op'] ?? '') === 'reload_checklist' && (string) ($op['name'] ?? '') === $field));

            if ($this->_restartsCells($field)) {
                $this->_forgetCells($field);
            }

            if ($asked && !$byForm) {
                foreach ($asked as $i) {
                    $sent = $this->_checklistsSent[$field] ?? [];
                    if (isset($sent['rows']) && $responseOps[$i]['items'] === $sent['sent']) {
                        $responseOps[$i]['items'] = $sent['rows'];
                    }
                    if (empty($responseOps[$i]['keep_marks'])) {
                        continue; // a resposta disse as marcas
                    }
                    if ($set || ($other && $drawn['table'])) {
                        $responseOps[$i]['selected'] = $drawn['selected'];
                        unset($responseOps[$i]['keep_marks']);
                    } elseif ($this->_action['from'] !== $this->_action['to']) {
                        unset($responseOps[$i]['keep_marks']);
                    }
                }
                continue;
            }
            if (!$byForm && !$set && !$other) {
                continue;
            }
            foreach ($asked as $i) {
                unset($responseOps[$i]);
            }
            $ops[] = [
                'op'       => 'reload_checklist',
                'name'     => $field,
                'items'    => $drawn['items'],
                'selected' => $drawn['selected'],
            ] + ($set || $other ? [] : ['keep_marks' => true]);
        }
        $responseOps = array_values($responseOps);

        return $ops;
    }

    /**
     * As marcas com que um campo de várias escolhas (grupo de caixas,
     * multi-entrada, select-check, multi-busca) ou a ordem da lista ordenável
     * foi desenhado. É o que uma ação que muda a seleção, sem redesenhar a
     * tela, leva ao navegador (ver choiceMarks).
     *
     * @param array<int|string,mixed> $options  valor => texto do que o campo oferece
     * @param list<int|string>        $selected na ordem em que o campo as mostra
     */
    public function choiceContent(string $field, array $options, array $selected, bool $table = false): void
    {
        if ($this->_drawingCells) {
            return; // ação por linha: vai dentro da recarga do checklist
        }
        $items = [];
        foreach ($selected as $value) {
            if (array_key_exists($value, $options)) {
                $label   = is_array($options[$value]) ? reset($options[$value]) : $options[$value];
                $items[] = ['value' => (string) $value, 'label' => is_scalar($label) || $label instanceof \Stringable ? (string) $label : ''];
            }
        }
        $this->_choicesDrawn[$field] = ['items' => $items, 'table' => $table];
    }

    /**
     * Os campos de várias escolhas cuja seleção a ação mudou, ou que são de
     * outro registro, viram ops `choice_marks` com o que o render desenhou.
     * Sem isto a resposta parcial deixava na tela as marcas do registro
     * anterior, e o Salvar as gravava neste (fórum #650).
     *
     * Fica de fora o campo cuja LISTA a ação trocou (a op `reload_*` ou o
     * redesenho já leva tudo) e o que a própria resposta recarrega.
     *
     * @param array<string,mixed>       $itemsBefore listas do formulário antes da ação
     * @param list<array<string,mixed>> $responseOps ops da resposta da ação
     * @return list<array<string,mixed>>
     */
    public function choiceMarks(array $itemsBefore, array $responseOps): array
    {
        if ($this->_action === null) {
            return [];
        }
        $reloaded = [];
        foreach ($responseOps as $op) {
            if (is_array($op) && str_starts_with((string) ($op['op'] ?? ''), 'reload_') && is_string($op['name'] ?? null)) {
                $reloaded[$op['name']] = true;
            }
        }
        $ops = [];
        foreach ($this->_choicesDrawn as $field => $drawn) {
            $field = (string) $field;
            if (isset($reloaded[$field]) || ($itemsBefore[$field] ?? null) !== ($this->items[$field] ?? null)) {
                continue;
            }
            $ofRecord = $drawn['table'] || isset($this->_known[self::LOADED]['k'][$field]);
            if ($this->_actionSetMarks($field) || ($ofRecord && $this->_openedOtherRecord($field))) {
                $ops[] = ['op' => 'choice_marks', 'name' => $field, 'items' => $drawn['items']];
            }
        }

        return $ops;
    }

    /**
     * As marcas com que o campo foi desenhado depois de uma ação que abriu
     * outro registro; null quando as do formulário já são as certas.
     *
     * @return list<string>|null
     */
    public function choiceOfOtherRecord(string $field): ?array
    {
        $drawn = $this->_choicesDrawn[$field] ?? null;

        return $drawn !== null && $drawn['table'] && $this->_action !== null && $this->_openedOtherRecord($field)
            ? array_column($drawn['items'], 'value') : null;
    }

    /**
     * A resposta levou ao navegador as marcas que o render desenhou: viram a
     * base do Salvar. Numa recarga da lista (`$reloaded`, as marcas dela), só
     * quando a ação abriu outro registro e as marcas são essas mesmas.
     */
    public function choiceDelivered(string $field, ?array $reloaded = null): void
    {
        $drawn = $this->_choicesDrawn[$field] ?? null;
        if ($drawn === null || ($reloaded !== null && ($this->_action === null || !$this->_openedOtherRecord($field)
            || array_diff(array_column($drawn['items'], 'value'), self::_markKeys($reloaded))
            || count($drawn['items']) !== count($reloaded)))) {
            return;
        }
        unset($this->_choicesDrawn[$field]);
        $this->_deliverRendered($field);
    }

    /**
     * As células do checklist `$field` estão sendo desenhadas para outro
     * registro? As ações por linha não têm nome no formulário da tela: o que
     * ele guarda delas é o que o navegador mandou do registro anterior.
     *
     * A tela que guarda o registro aberto em outra propriedade (`$clienteId`)
     * não diz que ele trocou: nela, a ação que informou as marcas do checklist
     * recomeça as células também.
     */
    public function cellsOfOtherRecord(?string $field): void
    {
        $this->_drawingCells   = $field !== null;
        $this->_cellNames      = [];
        $this->_cellsField     = (string) $field;
        $this->_cellsSent      = false;
        $this->_cellsOfAnother = $field !== null && $this->_restartsCells($field);
    }

    /** As ações por linha do checklist `$field` recomeçam nesta ação? */
    private function _restartsCells(string $field): bool
    {
        return $this->_action !== null && ($this->_openedOtherRecord($field)
            || ($this->_action['to'] === '' && (isset($this->_action['asked'][$field]) || !empty($this->_checklistsSent[$field]['marks']))));
    }

    /**
     * As ações por linha recomeçam: sai do formulário o valor que o navegador
     * mandou para elas, em todas as linhas que o checklist já desenhou, também
     * as que a lista de agora não tem. Fica o que a ação pôs.
     */
    private function _forgetCells(string $field): void
    {
        $owner = array_search($field, (array) ($this->_known[self::DECLARED]['cf'] ?? []), true);
        if ($owner === false) {
            return;
        }
        foreach ($this->_known[self::DECLARED]['k'] as $name => $of) {
            if ($of === $owner + 2 && !$this->_actionSetMarks((string) $name)) {
                unset($this->fields[$name]);
            }
        }
        $this->_dataCache = null;
    }

    /**
     * As linhas que a ação mandou com `reloadChecklist()`, para o checklist
     * desenhar as células delas com as mesmas colunas da tag. Null sem recarga.
     *
     * @internal chamado por MadRenderContext::checklistRowsSent()
     *
     * @return list<mixed>|null
     */
    public function checklistRowsSent(string $field): ?array
    {
        $this->_cellsSent = isset($this->_checklistsSent[$field]);

        return $this->_checklistsSent[$field]['sent'] ?? null;
    }

    /** @internal as linhas de checklistRowsSent() com as células prontas */
    public function checklistRowsDrawn(string $field, array $rows): void
    {
        $this->_checklistsSent[$field]['rows'] = array_values($rows);
    }

    /**
     * O que a pessoa pôs na ação por linha `$field` e ainda não salvou, quando
     * a recarga redesenha a linha com o mesmo registro aberto. Null = nada.
     */
    public function heldCell(string $field): mixed
    {
        return $this->_cellsSent && !$this->_cellsOfAnother ? ($this->fields[$field] ?? null) : null;
    }

    /** A célula de `$item` que acabou de ser desenhada esconde um valor não salvo? Pergunta e zera. */
    public function cellHides(int|string $item = '', mixed $html = ''): bool
    {
        [$hides, $this->_cellHides] = [$this->_cellHides, false];
        if ($this->_cellNames) {
            $this->_fieldCells[$hides ? $this->_cellsField . '|' . (int) $item : (string) $html] = true;
            $this->_known[self::DECLARED]['ci'][$this->_cellsField] = array_fill_keys($this->_cellNames, (int) $item) + ($this->_known[self::DECLARED]['ci'][$this->_cellsField] ?? []);
            $this->_cellNames = [];
        }

        return $hides;
    }

    /** O valor que o formulário guarda para `$field` é de uma linha do registro anterior? */
    public function isStaleCell(string $field): bool
    {
        return $this->_cellsOfAnother && !$this->_actionSetMarks($field);
    }

    /**
     * A recarga de `$field` vai para o navegador: o que este render leu do
     * banco para ele passa a ser a base do Salvar, como no HTML entregue
     * (renderDelivered). A ligação do registro aberto que a lista da op não
     * oferece não aparece na tela, não volta marcada no Salvar, e ninguém a
     * desmarcou (como MARK_NOT_DRAWN): fica fora da base.
     *
     * Trocar a lista com o MESMO registro aberto (campo dependente) não relê
     * nada e não passa por aqui: vale o que a lista nova oferece.
     *
     * @internal chamado por MadComponent::_noteResponseOps(), antes do marksDelivered()
     */
    public function checklistReloaded(string $field, mixed $items, mixed $selected): void
    {
        $key = $this->_checklistsDrawn[$field]['key'] ?? '';
        unset($this->_checklistsDrawn[$field]);
        if ($field === '' || $key === '' || !is_array($items)) {
            return;
        }
        if (isset($this->_renderingOffered[$field])) {
            $this->_openDeclared();
            $this->_known[self::DECLARED]['q'][$field] = $this->_renderingOffered[$field];
            unset($this->_renderingOffered[$field]);
        }
        $fresh = isset($this->_rendering[$field]) && empty($this->_rendering[$field]['add']);
        $this->_deliverRendered($field);

        $offered = [];
        foreach ($items as $item) {
            $value = is_array($item) ? ($item[$key] ?? null) : (is_object($item) ? ($item->$key ?? null) : null);
            if ($value === null) {
                return; // itens sem a chave: não dá para saber o que a lista oferece
            }
            $offered[] = $value;
        }
        $this->_rowsDelivered[$field] = [array_map(static fn ($item): array => (array) $item, $items), $key, null];
        $offered = array_fill_keys(self::_markKeys($offered), true);
        if ($fresh && isset($this->_known[$field]['k'])) {
            $this->_known[$field]['k'] = array_intersect_key($this->_known[$field]['k'], $offered);
        }
        if ($selected === null) {
            return;
        }

        // As marcas que o código leu nesta requisição para esta lista: são as
        // da op, e nenhuma outra lista lida tem as mesmas.
        $chosen  = self::_markKeys($selected);
        $matches = [];
        foreach ($this->_rendering as $name => $loaded) {
            if (!str_starts_with((string) $name, self::MARKS) || !is_array($loaded['k'] ?? null)) {
                continue;
            }
            $marks = array_map('strval', array_keys($loaded['k']));
            if (count($marks) === count($chosen) && !array_diff($marks, $chosen)) {
                $matches[] = (string) $name;
            }
        }
        if (count($matches) !== 1) {
            return;
        }
        $this->_rowsDelivered[$field][2] = substr($matches[0], strlen(self::MARKS));
        foreach (array_keys($this->_rendering[$matches[0]]['k']) as $mark) {
            $this->_rendering[$matches[0]]['k'][$mark] = isset($offered[(string) $mark]) ? '' : self::MARK_NOT_DRAWN;
        }
    }

    /**
     * As marcas que esta tela mostrava em `$list` para este pai — ou null
     * quando ela não tem base: registro novo, tela aberta antes desta versão,
     * tela que não leu as marcas com o `loadChecklist()`.
     *
     * @internal usado por MadChecklistTrait::saveChecklist()
     *
     * @return list<string>|null
     */
    public function marksShown(string $list, mixed $parentId): ?array
    {
        $known = $list !== '' ? $this->_knownFor(self::MARKS . $list, $parentId) : null;
        if ($known === null) {
            return null;
        }

        return array_map('strval', array_keys(array_filter($known, static fn ($mark): bool => $mark !== self::MARK_NOT_DRAWN)));
    }

    /**
     * Das ligações que o código da tela leu para `$list` (este pai), as que o
     * checklist NÃO desenhou: a lista da tela não oferece o item (filtro,
     * consulta própria, cadastro que quem edita não enxerga). Elas não voltam
     * marcadas no Salvar, e ninguém as desmarcou.
     *
     * @internal usado por MadChecklistTrait::saveChecklist()
     *
     * @return list<string>
     */
    public function marksNotDrawn(string $list, mixed $parentId): array
    {
        $known = $list !== '' ? $this->_knownFor(self::MARKS . $list, $parentId) : null;

        return array_map('strval', array_keys(array_filter((array) $known, static fn ($mark): bool => $mark === self::MARK_NOT_DRAWN)));
    }

    /**
     * O Salvar gravou `$list`: a tela continua mostrando marcado o que mandou
     * marcado (`$items`), e é disso que o Salvar seguinte parte. `$notDrawn`
     * são as ligações que continuam fora da lista da tela (ver marksNotDrawn).
     *
     * Só vale quando a transação em curso confirmar (`$owner` é um registro da
     * tabela gravada): se ela for desfeita, nada foi gravado e a base continua
     * a de antes — a tentativa seguinte ainda tem de incluir o que a pessoa
     * marcou.
     *
     * @internal usado por MadChecklistTrait::saveChecklist()
     *
     * @param list<int|string> $items    itens que a tela mandou marcados
     * @param list<int|string> $notDrawn ligações que o checklist não desenha
     */
    public function marksSaved(string $list, mixed $parentId, array $items, ?object $owner = null, array $notDrawn = []): void
    {
        if ($list === '' || $parentId === null || $parentId === '') {
            return;
        }

        $marks = array_fill_keys(self::selectionKeys($items), '');
        $marks += array_fill_keys(self::selectionKeys($notDrawn), self::MARK_NOT_DRAWN);
        $entry = ['p' => (string) $parentId, 'k' => $marks];
        $this->_afterCommit($owner, function () use ($list, $entry): void {
            $this->_known[self::MARKS . $list] = $entry;
        });
    }

    /**
     * Um checklist que o código da tela grava (fora do `mode="table"`)
     * terminou de montar a tela: `$selected` é o que ele mostra marcado,
     * `$drawn` as chaves dos itens que ele desenhou, `$label` o rótulo e
     * `$source` o Model das opções (`['model' => …, 'key' => …]`; vazio =
     * itens fixos ou consulta própria).
     *
     * O formulário anota, no estado cifrado, por campo:
     *
     *   - a lista de marcas que o código da tela leu NESTA requisição com o
     *     `loadChecklist()` e que este campo mostra (as marcas lidas são
     *     exatamente as dele, e nenhuma outra lista lida tem as mesmas). É por
     *     ela que o `saveChecklist()` acha o campo da lista que grava: o Model
     *     das opções, para conferir a marca nova (ReferenceGuard), e o nome da
     *     lista no aviso das marcas mudadas por fora;
     *   - nas marcas dessa lista, as ligações que o checklist NÃO desenhou
     *     (MARK_NOT_DRAWN): a lista da tela não oferece o item, ele não volta
     *     marcado, e o Salvar não pode tomá-lo por desmarcado;
     *   - o Model das opções e o rótulo.
     *
     * Duas listas com as mesmas marcas (ou dois campos mostrando a mesma): não
     * dá para saber qual é qual, e nenhuma fica ligada a campo — vale o que
     * valia antes.
     *
     * @internal chamado por MadRenderContext::checklistRendered()
     *
     * @param iterable<mixed>                         $drawn
     * @param array{model?: string, key?: string}|mixed $source
     */
    public function checklistDrawn(string $field, mixed $selected, iterable $drawn, string $label = '', mixed $source = null): void
    {
        if ($field === '' || $this->_openedBefore || $this->_editorScope !== null) {
            return;
        }

        $this->_openDeclared();
        $before = (array) ($this->_known[self::DECLARED][self::DRAWN_CHECKLISTS][$field] ?? []);
        $entry  = [];
        $model  = is_array($source) ? trim((string) ($source['model'] ?? '')) : '';
        if ($model !== '') {
            $entry['m'] = $model;
            $key        = trim((string) ($source['key'] ?? ''));
            if ($key !== '' && $key !== 'id') {
                $entry['k'] = $key;
            }
        }
        $label = trim((string) preg_replace('/\s+/u', ' ', strip_tags($label)));
        if ($label !== '') {
            $entry['l'] = $label;
        }
        // A aba é anotada pelo painel dela (desenhado depois); a lista, só
        // quando as marcas são lidas — o redesenho depois de uma ação mostra o
        // que o navegador mandou e continua sendo a mesma lista.
        foreach (['t', 'L'] as $part) {
            if (isset($before[$part])) {
                $entry[$part] = $before[$part];
            }
        }

        $chosen  = self::_markKeys($selected);
        $matches = [];
        foreach ($this->_rendering as $name => $loaded) {
            $name = (string) $name;
            if (!str_starts_with($name, self::MARKS) || !is_array($loaded['k'] ?? null)) {
                continue;
            }
            $marks = array_map('strval', array_keys($loaded['k']));
            if (count($marks) === count($chosen) && !array_diff($marks, $chosen)) {
                $matches[] = substr($name, strlen(self::MARKS));
            }
        }
        if (count($matches) === 1) {
            $list  = $matches[0];
            $owner = $this->_marksClaims[$list] ?? null;
            $marks = array_keys($this->_rendering[self::MARKS . $list]['k']);
            if ($owner === null || $owner === $field) {
                $this->_marksClaims[$list] = $field;
                $entry['L'] = $list;
                $offered = array_fill_keys(self::_markKeys(is_array($drawn) ? $drawn : iterator_to_array($drawn, false)), true);
                foreach ($marks as $item) {
                    $this->_rendering[self::MARKS . $list]['k'][$item] = isset($offered[(string) $item]) ? '' : self::MARK_NOT_DRAWN;
                }
                // A lista estava ligada a outro campo (a tela mudou): passa a ser deste.
                foreach ((array) ($this->_known[self::DECLARED][self::DRAWN_CHECKLISTS] ?? []) as $other => $drawnEntry) {
                    if ((string) $other !== $field && is_array($drawnEntry) && ($drawnEntry['L'] ?? null) === $list) {
                        unset($this->_known[self::DECLARED][self::DRAWN_CHECKLISTS][$other]['L']);
                    }
                }
            } else {
                // Dois campos mostram as mesmas marcas: nenhum dos dois é a lista.
                if ($owner !== '') {
                    unset($this->_known[self::DECLARED][self::DRAWN_CHECKLISTS][$owner]['L']);
                }
                unset($entry['L']);
                foreach ($marks as $item) {
                    $this->_rendering[self::MARKS . $list]['k'][$item] = '';
                }
                $this->_marksClaims[$list] = '';
            }
        }

        $this->_known[self::DECLARED][self::DRAWN_CHECKLISTS][$field] = $entry;
    }

    /**
     * Uma aba (`<mad-tab>`) foi desenhada: o texto dela é o nome, no aviso das
     * marcas, do checklist sem rótulo que estiver no painel dela.
     *
     * @internal chamado por MadRenderContext::tabRendered()
     */
    public function tabRendered(string $tab, string $label): void
    {
        if ($tab !== '') {
            $this->_tabLabels[$tab] = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($label), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        }
    }

    /**
     * O painel de uma aba (`<mad-tab-panel>`) foi desenhado com `$html`: os
     * checklists dele ficam com o nome da aba (o painel mais interno vale).
     *
     * @internal chamado por MadRenderContext::tabPanelRendered()
     */
    public function tabPanelRendered(string $tab, string $html): void
    {
        $drawn = $this->_known[self::DECLARED][self::DRAWN_CHECKLISTS] ?? null;
        if ($tab === '' || !is_array($drawn) || !preg_match_all('/data-mad-checklist="([^"]*)"/', $html, $m)) {
            return;
        }
        $label = $this->_tabLabels[$tab] ?? '';
        foreach ($m[1] as $field) {
            $field = html_entity_decode($field, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (isset($this->_tabbed[$field]) || !is_array($drawn[$field] ?? null)) {
                continue;
            }
            $this->_tabbed[$field] = true;
            if ($label !== '') {
                $this->_known[self::DECLARED][self::DRAWN_CHECKLISTS][$field]['t'] = $label;
            } else {
                unset($this->_known[self::DECLARED][self::DRAWN_CHECKLISTS][$field]['t']);
            }
        }
    }

    /**
     * As marcas que vão virar ligação NOVA em `$list` são de itens que a
     * consulta do Model das opções do checklist devolve para quem salva?
     *
     * O Model da ligação pode não ter `rules()` (e então a regra `exists` do
     * ReferenceGuard não confere nada): a requisição alterada ligava o
     * registro a um item que a lista de quem salva não mostra. É a mesma
     * segunda barreira do `mode="table"` (_guardSelectionSource), pelo Model
     * das opções que a TELA desenhou (estado cifrado).
     *
     * O campo é o que a tela desenhou com as marcas desta lista (ver
     * checklistDrawn). Sem isso — cadastro novo, marcas que a tela não leu com
     * o `loadChecklist()` — o checklist cujas marcas estão todas entre as que o
     * código manda gravar (o `$data->campo` de sempre). Só a marca que está no
     * campo é conferida: o item que o código da tela acrescenta por conta
     * própria, ou que ele pôs no campo com `set()` neste request, não veio do
     * navegador.
     *
     * @internal usado por MadChecklistTrait::saveChecklist()
     *
     * @param list<string> $entering itens que vão virar ligação nova
     * @param list<string> $wanted   tudo o que o código mandou gravar marcado
     *
     * @throws ReferenceViolation marca de um item que quem salva não enxerga
     */
    public function guardMarksSource(string $list, array $entering, array $wanted): void
    {
        $drawn = array_filter((array) ($this->_known[self::DECLARED][self::DRAWN_CHECKLISTS] ?? []), 'is_array');
        if ($entering === [] || $drawn === []) {
            return;
        }

        $fields = array_keys(array_filter($drawn, static fn (array $entry): bool => ($entry['L'] ?? null) === $list));
        if (count($fields) !== 1) {
            $wantedSet = array_fill_keys(self::_markKeys($wanted), true);
            $fields    = [];
            foreach (array_keys($drawn) as $field) {
                $marks = self::_markKeys($this->fields[$field] ?? null);
                if ($marks !== [] && array_diff_key(array_fill_keys($marks, true), $wantedSet) === []) {
                    $fields[] = $field;
                }
            }
        }

        $entering = self::_markKeys($entering);
        foreach ($fields as $field) {
            $field = (string) $field;
            if (isset($this->_assignedNow[$field])) {
                continue;
            }
            $check = array_values(array_intersect($entering, self::_markKeys($this->fields[$field] ?? null)));
            if (isset($this->_known[self::DECLARED]['q'][$field])) {
                // Seleção que a tela também conhece como campo (gravação por
                // vírgula): a mesma conferência dele.
                $this->_guardSelectionSource($field, $check);
                continue;
            }
            $source = $drawn[$field];
            // O checklist mostra a lista do `setItems()` quando o código põe
            // uma (fórum #512): a marca nova tem de estar nela também.
            if ($check !== [] && isset($source['m'])
                && (ReferenceGuard::outsideSource((string) $source['m'], (string) ($source['k'] ?? 'id'), $check) !== []
                    || $this->_outsideCodeList($field, ['cl' => 1] + $source, $check) !== [])) {
                ReferenceGuard::logRefused(sprintf('uma marca do checklist "%s"', $field));

                throw new ReferenceViolation(
                    [$field => self::_text('mad.form.selection_invalid', [], 'Um dos itens marcados não pode ser gravado: ele não está na sua lista ou não existe mais.')],
                    [$field],
                );
            }
        }
    }

    /** O nome da lista `$list` na tela (rótulo do checklist, ou o da aba dele), para o aviso das marcas. '' = sem nome conhecido. */
    private function _marksListLabel(string $list): string
    {
        foreach ((array) ($this->_known[self::DECLARED][self::DRAWN_CHECKLISTS] ?? []) as $entry) {
            if (is_array($entry) && ($entry['L'] ?? null) === $list) {
                return (string) ($entry['l'] ?? $entry['t'] ?? '');
            }
        }

        return '';
    }

    /**
     * Itens de uma lista de marcas como o `saveChecklist()` os compara: o
     * número do item em texto (`'7'`), como ele grava a ligação.
     *
     * @return list<string>
     */
    private static function _markKeys(mixed $value): array
    {
        return array_values(array_unique(array_map(
            static fn (string $item): string => (string) (int) $item,
            self::selectionKeys($value)
        )));
    }

    /**
     * Registra o que outra aba ou outra pessoa marcou e desmarcou, numa lista
     * gravada pelo código da tela, enquanto esta tela estava aberta: o Salvar
     * não desfez nada disso. A resposta da ação leva UM aviso com tudo (ver
     * getPendingFlOps).
     *
     * `$marked` / `$unmarked` são os nomes dos itens, como o usuário os vê;
     * `$markedMore` / `$unmarkedMore`, quantos outros não têm nome conhecido.
     * `$changed` / `$changedMore`: os itens que continuaram marcados e cujos
     * dados (o que o `$each` do `saveChecklist()` grava) foram mudados por
     * fora — e ficaram como a outra aba deixou.
     *
     * `$list` é a lista (o nome dela no formulário): o aviso diz o nome que
     * ela tem na tela — o rótulo do checklist, ou o da aba em que ele está.
     *
     * Com `$owner` (um registro da tabela gravada), o aviso só sai se a
     * transação em curso confirmar: o Salvar que falhou não manteve nada, e a
     * resposta dele é a do erro.
     *
     * @param list<string> $marked
     * @param list<string> $unmarked
     * @param list<string> $changed
     */
    public function warnMarksChanged(array $marked, array $unmarked, int $markedMore = 0, int $unmarkedMore = 0, ?object $owner = null, array $changed = [], int $changedMore = 0, string $list = ''): void
    {
        $label = $list !== '' ? $this->_marksListLabel($list) : '';
        $this->_afterCommit($owner, function () use ($marked, $unmarked, $changed, $markedMore, $unmarkedMore, $changedMore, $label): void {
            foreach (['marked' => [$marked, $markedMore], 'unmarked' => [$unmarked, $unmarkedMore], 'changed' => [$changed, $changedMore]] as $kind => [$names, $more]) {
                $named = [];
                foreach ($names as $name) {
                    $name = trim(strip_tags((string) $name));
                    if ($name !== '') {
                        $named[$name] = true;
                    } else {
                        $more++;
                    }
                }
                if (!$named && $more <= 0) {
                    continue;
                }
                $notice = $this->_marksNotice[$label][$kind] ?? ['names' => [], 'more' => 0];
                $notice['names'] += $named;
                $notice['more']  += max(0, $more);
                $this->_marksNotice[$label][$kind] = $notice;
            }
        });
    }

    /** O aviso (diálogo) do que foi marcado/desmarcado/mudado por fora, ou null se não há o que avisar. */
    private function _marksNoticeOp(): ?array
    {
        $texts = [
            'marked'   => [
                'mad.checklist.marked_elsewhere', 'Outra aba ou outra pessoa marcou :items enquanto esta tela estava aberta. Isso foi mantido.',
                'mad.checklist.marked_elsewhere_in', 'Em :list, outra aba ou outra pessoa marcou :items enquanto esta tela estava aberta. Isso foi mantido.',
            ],
            'unmarked' => [
                'mad.checklist.unmarked_elsewhere', 'Outra aba ou outra pessoa desmarcou :items enquanto esta tela estava aberta. Isso foi mantido.',
                'mad.checklist.unmarked_elsewhere_in', 'Em :list, outra aba ou outra pessoa desmarcou :items enquanto esta tela estava aberta. Isso foi mantido.',
            ],
            'changed'  => [
                'mad.checklist.changed_elsewhere', 'Outra aba ou outra pessoa alterou os dados de :items enquanto esta tela estava aberta. Isso foi mantido.',
                'mad.checklist.changed_elsewhere_in', 'Em :list, outra aba ou outra pessoa alterou os dados de :items enquanto esta tela estava aberta. Isso foi mantido.',
            ],
        ];

        $parts = [];
        foreach ($this->_marksNotice as $label => $kinds) {
            $label = (string) $label;
            foreach ($texts as $kind => [$key, $fallback, $keyIn, $fallbackIn]) {
                $names = array_map('strval', array_keys($kinds[$kind]['names'] ?? []));
                $more  = (int) ($kinds[$kind]['more'] ?? 0);
                if (!$names && $more <= 0) {
                    continue;
                }
                $items   = self::_marksItems($names, $more);
                $parts[] = $label !== ''
                    ? self::_text($keyIn, ['items' => $items, 'list' => $label], $fallbackIn)
                    : self::_text($key, ['items' => $items], $fallback);
            }
        }
        if (!$parts) {
            return null;
        }
        $tail     = self::_text('mad.checklist.changed_tail', [], 'Atualize a tela para ver a situação atual.');
        $reopen   = self::_text('mad.checklist.changed_reopen_tail', [], 'Abra o cadastro de novo para ver a situação atual.');
        $esc      = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

        return [
            'op'      => 'alert',
            // O diálogo aceita HTML: os nomes vêm do cadastro e vão escapados.
            'message' => $esc(implode(' ', [...$parts, $tail])),
            // Resposta que fecha a tela (cortina, modal): ver settleNoticeTails().
            'message_closed' => $esc(implode(' ', [...$parts, $reopen])),
            'type'    => 'warning',
            'title'   => self::_text('mad.checklist.changed_title', [], 'Alterado em outra aba ou por outra pessoa'),
        ];
    }

    /**
     * Os itens do aviso das marcas, como a pessoa os vê: “Financeiro” e
     * “Vendas”; “Financeiro” e mais 2; 3 itens.
     *
     * @param list<string> $names
     */
    private static function _marksItems(array $names, int $more): string
    {
        $more += max(0, count($names) - self::MARKS_NAMED);
        $names = array_map(static fn (string $name): string => '“' . $name . '”', array_slice($names, 0, self::MARKS_NAMED));

        if (!$names) {
            return $more === 1
                ? self::_text('mad.checklist.items_one', [], '1 item')
                : self::_text('mad.checklist.items_many', ['count' => $more], ':count itens');
        }

        $and = ' ' . self::_text('mad.detail.and', [], 'e') . ' ';
        if ($more > 0) {
            return implode(', ', $names) . $and . self::_text('mad.checklist.more', ['count' => $more], 'mais :count');
        }
        $last = array_pop($names);

        return $names ? implode(', ', $names) . $and . $last : (string) $last;
    }

    // ── O que a TELA declarou × o que o navegador manda ──────────────────────
    //
    // O navegador manda, junto de toda ação, os campos da tela (`mad_model`),
    // as linhas de cada Lista de itens / Detail Form e o editor do detalhe em
    // edição. Tudo isso caía em `$fields` sem conferência — e de `$fields` sai
    // o que o Salvar grava. Quem tinha a tela gravava, mexendo na requisição,
    // qualquer coluna do registro que o Model aceitasse (o status, o saldo, o
    // dono) e qualquer coluna da linha, tivesse a tela campo para ela ou não.
    //
    // A regra: do navegador o formulário só aceita o que a tela DECLAROU —
    //   - os campos `<mad-*>` do formulário (visíveis, ocultos, somente
    //     leitura, desabilitados, escondidos por condição);
    //   - o campo escrito à mão que o SERVIDOR desenhou ligado ao formulário
    //     (`mad:model`, `mad:click="$set(...)"`), na tela ou num trecho que uma
    //     ação devolveu;
    //   - os campos de um diálogo que o código abriu (MadConfirm::field);
    //   - as colunas da grade e do editor de cada Lista de itens / Detail Form;
    //   - o que o código liberou com accept().
    // O resto que chega é recusado, vai para o log e o Salvar segue com o que
    // é da tela. O que o CÓDIGO atribui (`set()`, extras, o gancho de gravação
    // da linha, o que o Model e o framework carimbam) não passa por aqui.
    //
    // O que a tela declarou viaja no estado cifrado (`$_known[DECLARED]`), não
    // no token `__mad_form`: o token é o navegador quem devolve, e dá para
    // omiti-lo ou trocá-lo pelo de outra tela.

    /** Este formulário sabe o que a tela declarou? (false = tela aberta antes desta versão, que aceita como sempre) */
    public function declares(): bool
    {
        return isset($this->_known[self::DECLARED]);
    }

    /**
     * A tela desenhou `$field` com uma tag de campo (`<mad-input-field>`,
     * `<mad-select-field>`…) neste formulário? O `mad:model` escrito à mão na
     * marcação não conta: liga uma propriedade da tela, não um campo.
     *
     * @internal chamado por MadComponent::_applyModelValues() (campo homônimo de propriedade pública, fw#312)
     */
    public function declaresField(string $field): bool
    {
        return isset($this->_known[self::DECLARED]['t'][$field]);
    }

    /**
     * Libera campos que o navegador manda sem que o servidor os tenha
     * desenhado ligados ao formulário: campo criado por JavaScript, valor
     * enviado por `MadWire.call(el, 'acao', [], {campo: valor})` /
     * `MadWire.set()`, lista montada só no navegador.
     *
     * Chame no `mount()` (ou no `onEdit()`): fica guardado no estado da tela.
     *
     *   public function mount(array $params = []): void
     *   {
     *       $this->form = new MadForm('form');
     *       $this->form->accept('latitude', 'longitude');
     *   }
     *
     * Não é preciso para os campos `<mad-*>`, para o campo HTML escrito à mão
     * no Blade com `mad:model` nem para os campos de um MadConfirm: esses a
     * tela já declara ao ser desenhada.
     */
    public function accept(string ...$fields): static
    {
        // Tela de antes desta versão: já aceita tudo, e continua assim até ser
        // recarregada (criar a anotação agora recusaria o resto da tela).
        if ($this->_openedBefore) {
            return $this;
        }
        $this->_openDeclared();
        foreach ($fields as $field) {
            if ($field !== '') {
                $this->_known[self::DECLARED]['k'][$field] = 1;
            }
        }

        return $this;
    }

    /** @internal o formulário acabou de ser reconstituído do estado da tela (MadComponent::_setState) */
    public function hydratedFromState(): void
    {
        $this->_openedBefore = !isset($this->_known[self::DECLARED]);
        // Caminho de trabalho relativo não é lido: antes de o código da tela
        // rodar, dá lugar a um marcador que não é arquivo.
        foreach ($this->fields as $name => $value) {
            if (\Mad\Service\MadDbFile::isOldPath($value)) {
                $this->fields[$name] = \Mad\Service\MadDbFile::emptyMarker();
                $this->_known[self::DB_FILES][$name] = ['old' => 1];
            }
        }
        foreach (array_keys((array) ($this->_known[self::DB_FILES] ?? [])) as $name) {
            $this->_dbFilesOpened[$name] = $this->fields[$name] ?? null;
        }
    }

    // ── Arquivo guardado no banco (storage="db") ──────────────────────────────

    /** Alguma coluna do registro pode ser um arquivo (stream do banco, ou texto longo em base64)? */
    private function _mayHoldFile(array $data): bool
    {
        foreach ($data as $value) {
            if (is_resource($value) || (is_string($value) && strlen($value) > 100
                && strspn($value, 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/=', 0, 100) === 100)) {
                return true;
            }
        }

        return false;
    }

    /**
     * O arquivo que o campo `$name` mostra, com os endereços de baixar e ver.
     * O registro de onde ele é lido vem do que o servidor abriu (o `fill()`
     * deste pedido ou o estado cifrado); o valor do campo não o escolhe. O
     * conteúdo sai do estado da tela e dá lugar a um marcador.
     *
     * Formulário preenchido sem o registro (`fill($lista)`): não há o que
     * conferir na hora de baixar. O nome aparece sem endereço, e o conteúdo que
     * o código da tela pôs fica numa cópia de trabalho para a ação própria.
     *
     * @internal chamado por MadRenderContext::dbFile() (`<mad-file-field>`)
     *
     * @return array{name: string, url: string, preview: string, reload: bool}|null
     */
    public function dbFile(string $name, mixed $value, string $nameColumn, string $shownName, string $screen = ''): ?array
    {
        $db    = \Mad\Service\MadDbFile::class;
        $entry = (array) ($this->_known[self::DB_FILES][$name] ?? []);
        $ptr   = $db::isPointer($value);

        if ($value === null || $value === '' || is_array($value) || (is_resource($value) && $db::text($value) === '')) {
            $this->_known[self::DB_FILES][$name] = [];

            return null;
        }

        $ref = $this->_dbFileRef($name, $value);
        if ($ref !== null) {
            $ref['n'] = $nameColumn;
            $text  = $ptr ? '' : $db::text($value);
            $entry = ['r' => $ref, 't' => $ptr ? '' : $db::inlineTypeOf($text), 'c' => $db::version($ref, $text)];
        } elseif (isset($entry['r']) && ($ptr || $this->showsDbValue($name, $value))) {
            $entry['r']['n'] = $nameColumn;
        } elseif (!$ptr && ($this->_sourceRecord !== null || !empty($this->_assignedNow[$name]))
            && strlen($text = $db::text($value)) > 100 && base64_decode($text, true) !== false) {
            $bytes = $db::bytes($text);
            $entry = [
                'h' => $db::copyOf($bytes, [static::class, $this->name, $name]),
                'u' => $db::person(),
                't' => $db::inlineType($bytes),
            ];
        } elseif (!$ptr || !(isset($entry['h']) || isset($entry['old']))) {
            $entry = [];
        }

        $this->_known[self::DB_FILES][$name] = $entry;
        if ($entry !== []) {
            $this->fields[$name] = $this->_dbFileMarker($entry);
        } elseif ($ptr) {
            $this->fields[$name] = $db::emptyMarker();
        } else {
            $this->fields[$name] = is_string($value) && strlen($value) <= 100 ? $value : '';
        }

        $type = (string) ($entry['t'] ?? '');
        $file = ['name' => $db::label($shownName, $type), 'url' => '', 'preview' => '', 'reload' => isset($entry['old'])];
        if (!isset($entry['r'])) {
            if ($entry === [] && $shownName === '' && !$ptr) {
                $file['name'] = $db::label($value);
            }

            return $file;
        }
        // O que ESTA tela gravou depois de abrir: outro arquivo, ou nenhum.
        $base = $this->_fileBase($name, $db::key($entry['r']));
        if ($base !== null && $base['path'] === '') {
            return null;
        }
        if ($base !== null) {
            $file['name'] = $db::label($base['path'], $type);
        }
        $file['url'] = $this->_dbFileUrl($name, $entry, false, $screen);
        if ($type !== '') {
            $file['preview'] = $this->_dbFileUrl($name, $entry, true, $screen);
        }

        return $file;
    }

    /** O registro de onde veio o valor `$value` do campo, ou null se ele não é o que o banco entregou. */
    private function _dbFileRef(string $name, mixed $value): ?array
    {
        $ref = \Mad\Service\MadDbFile::reference($this->_sourceRecord, $name);
        if ($ref !== null) {
            return $this->_sourceRecord->getAttribute($name) === $value ? $ref : null;
        }
        $origin = $this->_known[self::LOADED]['o'] ?? null;
        if ($this->_sourceRecord === null && is_array($origin) && is_string($value) && empty($this->_assignedNow[$name])
            && ($this->_known[self::LOADED]['k'][$name] ?? null) === self::_fingerprint($value)) {
            return ['f' => $name] + $origin;
        }

        return null;
    }

    /** @internal o valor é o conteúdo que este formulário já trocou pelo marcador neste pedido? */
    public function showsDbValue(string $name, mixed $value): bool
    {
        return isset($this->_known[self::DB_FILES][$name]['r'])
            && \Mad\Service\MadDbFile::isPointer($this->fields[$name] ?? null)
            && \Mad\Service\MadDbFile::reference($this->_sourceRecord, $name) !== null
            && $this->_sourceRecord->getAttribute($name) === $value;
    }

    private function _dbFileMarker(array $entry): string
    {
        if (!isset($entry['r']) && !isset($entry['h'])) {
            return \Mad\Service\MadDbFile::emptyMarker();
        }

        return \Mad\Service\MadDbFile::marker($entry['r'] ?? ['h' => $entry['h']], (string) ($entry['t'] ?? ''));
    }

    private function _dbFileUrl(string $name, array $entry, bool $view, string $screen = ''): string
    {
        if ($screen === '') {
            $component = MadFormRegistry::actingScreen();
            $screen    = $component !== null ? get_class($component) : '';
        }

        return \Mad\Service\MadDbFile::url($entry['r'], $view, (array) ($this->_known[self::DENIED][$name] ?? []), $screen, (string) ($entry['c'] ?? ''));
    }

    /**
     * Antes do código da tela: cada campo `storage="db"` passa a ter o caminho
     * completo de um arquivo que existe, com o conteúdo do registro lido agora.
     *
     * @internal chamado por MadComponentHandler
     */
    public function openDbFiles(): void
    {
        $db = \Mad\Service\MadDbFile::class;
        foreach ((array) ($this->_known[self::DB_FILES] ?? []) as $name => $entry) {
            $name = (string) $name;
            if (!is_array($entry) || $this->isDenied($name) || !$db::isPointer($this->fields[$name] ?? null)) {
                continue;
            }
            if (isset($entry['h'])) {
                if (($entry['u'] ?? '') !== '' && $entry['u'] === $db::person()) {
                    $this->fields[$name] = $db::pathOf($entry['h']);
                }
            } elseif (isset($entry['r'])) {
                $record = $db::record($entry['r']);
                if ($record === null) {
                    continue; // não enxerga mais o registro: fica o marcador, que não é arquivo
                }
                $text = $db::text($record->getAttribute($entry['r']['f']));
                $this->fields[$name] = match (true) {
                    $text === ''             => '',
                    $db::isStoredPath($text) => $text,
                    default                  => $db::pathOf($db::copyOf($db::bytes($text), $entry['r'])),
                };
            }
            $this->_dbFilesOpened[$name] = $this->fields[$name];
        }
        $this->_dataCache = null;
    }

    /**
     * Depois dos valores do navegador: um `<input type="file">` não manda
     * valor. O que chegou com o nome de um campo `storage="db"` é descartado.
     *
     * @internal chamado por MadComponentHandler
     */
    public function keepDbFiles(): void
    {
        foreach ($this->_dbFilesOpened as $name => $value) {
            if (empty($this->_assignedNow[$name]) && ($this->fields[$name] ?? null) !== $value) {
                $this->fields[$name] = $value;
                $this->_dataCache    = null;
            }
        }
    }

    /**
     * O que vai para o estado da tela: o marcador no lugar do caminho e do
     * stream do banco (que não viaja no estado).
     *
     * @param  array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function _withDbMarkers(array $values): array
    {
        foreach ($values as $name => $value) {
            if (is_resource($value)) {
                $ref = $this->_dbFileRef((string) $name, $value);
                if ($ref === null) {
                    continue;
                }
                $text = \Mad\Service\MadDbFile::text($value);
                $this->_known[self::DB_FILES][$name] = ['r' => $ref, 't' => \Mad\Service\MadDbFile::inlineTypeOf($text), 'c' => \Mad\Service\MadDbFile::version($ref, $text)];
            } elseif (!is_string($value) || !isset($this->_known[self::DB_FILES][$name]) || !(
                \Mad\Service\MadDbFile::isPointer($value) || $value === ($this->_dbFilesOpened[$name] ?? null))) {
                continue;
            }
            $entry = $this->_known[self::DB_FILES][$name];
            if ($entry !== [] && $value !== '') {
                $values[$name] = $this->_dbFileMarker($entry);
            }
        }

        return $values;
    }

    private function _openDeclared(): void
    {
        if (!isset($this->_known[self::DECLARED]) || !is_array($this->_known[self::DECLARED])) {
            // `n`: a tela foi desenhada por uma versão que anota o que o Salvar
            // não grava (ver _fieldsWithoutColumn). `w`: e por uma versão que
            // anota ONDE cada campo grava fora da coluna do registro (ver
            // declareWrites) — sem ela a tela é de antes, e grava como sempre.
            $this->_known[self::DECLARED] = ['p' => '', 'k' => [], 'd' => [], 'n' => 1, 'w' => []];
        }
        foreach (['k', 'd'] as $part) {
            if (!is_array($this->_known[self::DECLARED][$part] ?? null)) {
                $this->_known[self::DECLARED][$part] = [];
            }
        }
    }

    /**
     * "Visível para" (fórum #346): o bloco destes campos NÃO foi desenhado para
     * o usuário da tela (o `if` que o MadBlade põe em volta negou). O valor sai
     * do formulário — e do estado que vai ao navegador —, a declaração sai
     * também (uma declaração de render anterior não reabre o campo), e a regra
     * fica no estado cifrado para o Salvar reavaliar: o que o navegador mandar
     * para eles é recusado, a validação os pula e a coluna fica com o valor do
     * banco.
     *
     * @param  list<string>  $names
     * @param  list<string>  $groups
     * @param  list<string>  $users
     *
     * @internal chamado por MadFormRegistry::denyFields()
     */
    public function denyFields(array $names, array|string $groups, array|string $users): void
    {
        $this->restrictFields($names, $groups, $users, true);
    }

    /**
     * Anota a regra "Visível para" dos campos (negados ou não): o Salvar a
     * reavalia para o usuário LOGADO, então o estado desta tela levado para a
     * sessão de quem não vê não libera o campo. Negado (`$denied`), o valor e a
     * declaração saem já.
     *
     * @param  list<string>  $names
     *
     * @internal chamado por MadFormRegistry::denyFields() / guardFields()
     */
    public function restrictFields(array $names, array|string $groups, array|string $users, bool $denied): void
    {
        $groups = is_array($groups) ? $groups : \Mad\Security\VisibleFor::parse($groups);
        $users  = is_array($users) ? $users : \Mad\Security\VisibleFor::parse($users);
        foreach ($names as $name) {
            $name = (string) $name;
            if ($name === '' || $name[0] === '@') {
                continue;
            }
            if (!is_array($this->_known[self::DENIED] ?? null)) {
                $this->_known[self::DENIED] = [];
            }
            // Bloco restrito dentro de outro: as duas regras ficam (todas têm de
            // deixar). A chave é a regra: o próximo desenho não duplica.
            $rule = ['g' => array_values($groups), 'u' => array_values($users)];
            $this->_known[self::DENIED][$name][md5(serialize($rule))] = $rule;
            if ($denied) {
                unset($this->fields[$name], $this->_known[self::DECLARED]['k'][$name]);
            }
        }
        $this->_dataCache = null;
    }

    /**
     * O campo é de bloco "Visível para" que o usuário LOGADO não vê? A regra é
     * reavaliada a cada requisição (nunca vem do navegador): quem ganhou o
     * grupo depois vê o bloco no próximo desenho.
     */
    public function isDenied(string $field): bool
    {
        $rules = $this->_known[self::DENIED][$field] ?? null;

        return is_array($rules) && !\Mad\Security\VisibleFor::allowsAll($rules);
    }

    /**
     * Anota a regra "Somente leitura para" do campo (fórum #496). Vale para quem
     * está travado e para quem não está: o Salvar reavalia para o usuário
     * LOGADO, então o estado desta tela levado para a sessão de quem está
     * travado não libera o campo. Mais de uma regra no mesmo campo: basta uma
     * travar.
     *
     * @param  list<string>  $groups
     * @param  list<string>  $users
     *
     * @internal chamado por MadFormRegistry::readonlyFor()
     */
    public function restrictEdit(string $name, array $groups, array $users, ?string $default = null): void
    {
        if ($name === '' || $name[0] === '@' || ($groups === [] && $users === [])) {
            return;
        }
        if (!is_array($this->_known[self::RO_FOR] ?? null)) {
            $this->_known[self::RO_FOR] = [];
        }
        $rule = ['g' => array_values($groups), 'u' => array_values($users)];
        if ($default !== null) {
            $rule['d'] = $default;
        }
        $this->_known[self::RO_FOR][$name][md5(serialize($rule))] = $rule;
    }

    /**
     * O campo tem "Somente leitura para" e o usuário LOGADO está travado? A
     * regra vem do estado cifrado (nunca do navegador) e é reavaliada a cada
     * requisição: quem saiu do grupo edita no próximo desenho.
     */
    public function isReadonlyFor(string $field): bool
    {
        $rules = $this->_known[self::RO_FOR][$field] ?? null;

        return $rules !== null && \Mad\Security\ReadonlyFor::locksAny($rules);
    }

    /**
     * Campo travado: o que o navegador manda só entra no cadastro novo, com o
     * campo ainda sem valor e igual ao "Valor padrão" literal da tag — o mesmo
     * que a tela mostrou. Registro aberto, valor posto pelo código ou qualquer
     * outro valor: fica o que o formulário já tem.
     */
    private function _takesLockedDefault(string $field, mixed $value): bool
    {
        if (isset($this->_known[self::LOADED]['k'][$field]) || !is_scalar($value)) {
            return false;
        }
        $current = $this->fields[$field] ?? null;
        if ($current !== null && $current !== '' && $current !== []) {
            return false;
        }
        foreach ((array) ($this->_known[self::RO_FOR][$field] ?? []) as $rule) {
            if (is_array($rule) && isset($rule['d']) && (string) $rule['d'] !== '' && (string) $rule['d'] === (string) $value) {
                $this->noteBrowserValue($field, $value);

                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function _withoutDenied(array $values): array
    {
        if (empty($this->_known[self::DENIED])) {
            return $values;
        }
        foreach (array_keys($values) as $name) {
            if ($this->isDenied((string) $name)) {
                unset($values[$name]);
            }
        }

        return $values;
    }

    /**
     * Um campo do formulário foi desenhado (tag `<mad-*>`) ou aberto num
     * diálogo pelo código (MadConfirm::field).
     *
     * `$type` é o tipo com que a tag se registrou. O Editor HTML fica anotado
     * à parte: o conteúdo dele é exibido como HTML, e por isso é limpo sempre
     * que chega do navegador — ver cleanFromBrowser().
     *
     * @internal chamado por MadFormRegistry::register() e MadConfirm
     */
    public function declareField(string $name, string $type = ''): void
    {
        if ($name === '' || $this->_openedBefore) {
            return;
        }
        $html = $type === self::HTML_EDITOR;
        // Dentro de <mad-detail-fields>: coluna da linha, não campo da tela.
        if ($this->_editorScope !== null) {
            $this->_editorFields[$this->_editorScope][$name] = $html ? 2 : 1;

            return;
        }
        $this->_openDeclared();
        if ($this->_drawingCells) {
            $this->_cellNames[] = $name;
        } else {
            $this->_outsideCells[$name] = true;
        }
        $this->_known[self::DECLARED]['k'][$name] = isset($this->_outsideCells[$name]) ? 1 : $this->_cellOwner();
        if ($type !== 'checkbox-group' && $this->heldCell($name) !== null) {
            $this->_cellHides = true; // só o grupo de caixas desenha o valor não salvo (heldCell)
        }
        // Desenhado por uma tag de campo (`<mad-*-field>`), não só ligado por
        // `mad:model` na marcação: é campo do formulário mesmo quando a tela tem
        // propriedade com o mesmo nome — ver declaresField().
        if ($type !== '') {
            $this->_known[self::DECLARED]['t'][$name] = 1;
            $this->_takeOffered($name);
        }
        if ($html) {
            $this->_known[self::DECLARED]['z'][$name] = 1;
        } elseif ($type !== '' && isset($this->_known[self::DECLARED]['z'][$name])) {
            // A tela passou a desenhar o campo com outra tag.
            unset($this->_known[self::DECLARED]['z'][$name]);
            if ($this->_known[self::DECLARED]['z'] === []) {
                unset($this->_known[self::DECLARED]['z']);
            }
        }
    }

    /** Anotação do campo desenhado numa célula: de que checklist ele é (`cf`), a partir de 2. Ver _forgetCells. */
    private function _cellOwner(): int
    {
        $lists = (array) ($this->_known[self::DECLARED]['cf'] ?? []);
        $at    = array_search($this->_cellsField, $lists, true);
        if ($at === false) {
            $at = count($lists);
            $this->_known[self::DECLARED]['cf'][] = $this->_cellsField;
        }

        return $at + 2;
    }

    /** @internal o `<mad-detail-fields>` de `$detail` começa a ser desenhado (detail-form.blade) */
    public function beginDetailEditor(string $detail): void
    {
        $this->_editorScope = $detail;
        $this->_editorFields[$detail] = [];
        $this->_nestedLists[$detail] = [];
        $this->_editorSources[$detail] = [];
        $this->_editorImages[$detail] = [];
    }

    /** @internal fim do `<mad-detail-fields>` — `$html` é o que ele desenhou */
    public function endDetailEditor(string $html = ''): void
    {
        $this->_editorScope = null;
        $this->skipInScan($html);
    }

    /**
     * Listas de itens da LINHA de um detalhe (fw#251): `<mad-field-list>` com
     * `model` + `foreign-key` desenhada dentro do `<mad-detail-fields>`.
     * detalhe => nome da lista => ['m' => Model, 'f' => chave estrangeira,
     * 'c' => colunas, 'x' => metadado de coluna para o Salvar].
     *
     * @var array<string, array<string, array<string,mixed>>>
     */
    private array $_nestedLists = [];

    /**
     * Detalhe cujo editor (`<mad-detail-fields>`) está sendo desenhado agora.
     *
     * @internal usado pela view do field-list
     */
    public function detailEditorScope(): ?string
    {
        return $this->_editorScope;
    }

    /**
     * Uma Lista de itens com Model e chave estrangeira foi desenhada dentro do
     * editor do detalhe `$detail`: ela é da LINHA. As linhas dela viajam dentro
     * da linha do detalhe (na chave `$name`) e são gravadas junto com ela, com
     * a chave estrangeira apontando para a linha — ver _saveNestedLists().
     *
     * Model, chave estrangeira e colunas ficam no estado da tela: o Salvar não
     * os lê do que o navegador devolve.
     *
     * @internal chamado pela view do field-list
     *
     * @param list<string>               $columns
     * @param array<string,array<string,mixed>> $colMeta force-case / strip-mask das colunas
     * @param array<string,string>       $labels  coluna => rótulo (mensagens do Salvar)
     * @param string                     $label   rótulo da lista (mensagens do Salvar)
     * @param array<string,string>       $fileColumns colunas de arquivo => 'f' (um) | 'm' (vários)
     */
    public function declareNestedList(string $detail, string $name, string $model, string $foreignKey, array $columns, array $colMeta = [], array $labels = [], string $label = '', array $fileColumns = []): void
    {
        if ($detail === '' || $name === '' || $model === '' || $foreignKey === '' || $this->_openedBefore) {
            return;
        }
        $shown = [];
        foreach ($columns as $column) {
            if (is_string($column) && $column !== '') {
                $shown[$column] = 1;
            }
        }
        $entry = ['m' => $model, 'f' => $foreignKey, 'c' => $shown];
        if ($colMeta) {
            $entry['x'] = $colMeta;
        }
        $labels = array_filter($labels, static fn ($text): bool => is_string($text) && $text !== '');
        if ($labels) {
            $entry['t'] = $labels;
        }
        if ($label !== '') {
            $entry['l'] = $label;
        }
        $files = [];
        foreach ($fileColumns as $column => $kind) {
            if (is_string($column) && isset($shown[$column])) {
                $files[$column] = $kind === 'm' ? 'm' : 'f';
            }
        }
        if ($files) {
            $entry['fc'] = $files;
        }
        $this->_nestedLists[$detail][$name] = $entry;
    }

    /** O detalhe `$detail` tem Lista de itens da linha neste render? @internal */
    public function hasNestedLists(string $detail): bool
    {
        return !empty($this->_nestedLists[$detail]);
    }

    /** Nome com que o formulário lembra as linhas da lista `$list` sob a linha `$rowKey` do detalhe. */
    private static function _nestedKnownName(string $detail, string $list, mixed $rowKey): string
    {
        return $detail . '>' . $list . '#' . (string) $rowKey;
    }

    /**
     * Põe em cada linha do detalhe `$detail` as linhas das Listas de itens
     * DELA, lidas pela chave estrangeira = chave da linha, e anota o que foi
     * entregue (o Salvar só apaga o item que a tela mostrou e o usuário tirou).
     *
     * Leitura que falha: as linhas seguem sem a lista — e, sem a lista, o
     * Salvar não toca nos itens daquela linha.
     *
     * @internal chamado pela view do detail-form, depois de desenhar o editor
     *
     * @param  list<array<string,mixed>> $rows linhas do detalhe (já com `__id`)
     * @return list<array<string,mixed>>
     */
    public function loadNestedRows(string $detail, array $rows): array
    {
        $nested = $this->_nestedLists[$detail] ?? [];
        $known  = $this->_known[$detail]['k'] ?? null;   // chave da linha => __id
        if (!$nested || !$rows) {
            return $rows;
        }

        $keyOf = [];   // __id => chave da linha
        foreach (is_array($known) ? $known : [] as $rowKey => $rowId) {
            if ($rowId !== '') {
                $keyOf[(string) $rowId] = $rowKey;
            }
        }

        foreach ($nested as $name => $meta) {
            // O que ficou lembrado de uma linha que o detalhe não tem mais.
            $prefix = $detail . '>' . $name . '#';
            $alive  = array_fill_keys(array_map('strval', array_values($keyOf)), 1);
            foreach (array_keys($this->_known) as $knownName) {
                if (is_string($knownName) && str_starts_with($knownName, $prefix)
                    && !isset($alive[substr($knownName, strlen($prefix))])) {
                    unset($this->_known[$knownName]);
                }
            }
            if (!$keyOf) {
                continue;
            }

            $byParent = [];   // chave da linha => [[linha, chave do item], …]
            try {
                $cls   = \Mad\Form\ModelOptionsLoader::resolveModelClass((string) $meta['m']);
                $probe = new $cls();
                $fk    = (string) $meta['f'];
                $items = $this->_readDetailRows($cls::query()->whereIn($fk, array_values($keyOf)), $probe);
                foreach ($items as $item) {
                    $all  = \Mad\Security\RecordOutput::toArray($item);
                    $line = [];
                    foreach (array_keys((array) $meta['c']) as $column) {
                        if (array_key_exists($column, $all) && (is_scalar($all[$column]) || $all[$column] === null)) {
                            $line[$column] = $all[$column];
                        }
                    }
                    $byParent[(string) $item->getAttribute($fk)][] = [$line, $item->getKey(), $item];
                }
            } catch (\Throwable $e) {
                error_log('[MadForm::loadNestedRows] falha ao carregar a lista "' . $name . '" das linhas de "'
                    . $detail . '" (model=' . ($meta['m'] ?? '') . ', fk=' . ($meta['f'] ?? '')
                    . ') — as linhas abrem sem os itens e o Salvar NAO vai apagar nada: ' . $e->getMessage());
                continue;
            }

            foreach ($rows as $i => $row) {
                $rowId = is_scalar($row['__id'] ?? null) ? (string) $row['__id'] : '';
                if ($rowId === '' || !isset($keyOf[$rowId]) || is_array($row[$name] ?? null)) {
                    continue;
                }
                $rowKey = $keyOf[$rowId];
                $found  = $byParent[(string) $rowKey] ?? [];
                $list   = FieldListColumn::normalizeRows(array_column($found, 0));
                $loaded = [];
                foreach ($list as $j => $line) {
                    $itemKey = $found[$j][1] ?? null;
                    if ($itemKey !== null && $itemKey !== '') {
                        $loaded[$itemKey] = (string) ($line['__id'] ?? '');
                    }
                }
                $rows[$i][$name] = $list;
                $this->_remember(self::_nestedKnownName($detail, (string) $name, $rowKey), $rowKey, $loaded);
                if ($loaded === []) {
                    $this->_rememberKeyless(self::_nestedKnownName($detail, (string) $name, $rowKey), array_column($found, 2), $fk);
                }
            }
        }

        return $rows;
    }

    /**
     * Grava as Listas de itens da linha `$child` do detalhe `$detailName`
     * (fw#251), pelo mesmo caminho das linhas do detalhe: chave estrangeira =
     * chave da linha, cada item decidido por ele mesmo, e só é apagado o item
     * que a tela mostrou e não voltou.
     *
     * De cada item só entram as colunas que a lista tem (e o `__id`).
     *
     * @param array<string,array<string,mixed>> $nestedMeta o que a TELA declarou (estado)
     * @param array<string,mixed>               $lists      nome da lista => linhas vindas do navegador
     */
    private function _saveNestedLists(array $nestedMeta, array $lists, string $detailName, object $child): void
    {
        $childKey = method_exists($child, 'getKey') ? $child->getKey() : null;
        if ($childKey === null || $childKey === '') {
            return;
        }

        foreach ($lists as $name => $items) {
            $meta = $nestedMeta[$name] ?? null;
            if (!is_array($meta) || empty($meta['m']) || empty($meta['f']) || !is_array($items)) {
                continue;
            }
            $allowed = (array) ($meta['c'] ?? []);
            $clean   = [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $line = [];
                foreach ($item as $column => $value) {
                    $column = (string) $column;
                    if (($column === '__id' || isset($allowed[$column])) && (is_scalar($value) || $value === null)) {
                        $line[$column] = $value;
                    }
                }
                $clean[] = $line;
            }
            if (!empty($meta['x'])) {
                $clean = MadFormRegistry::transformRowsWith((array) $meta['x'], $clean);
            }
            if (!empty($meta['fc'])) {
                $clean = $this->_withoutForeignNestedPaths($meta, $clean, $childKey, $detailName . '>' . $name);
            }

            $this->_saveDetailRows(
                (string) $meta['m'],
                (string) $meta['f'],
                $child,
                $clean,
                null,
                self::_nestedKnownName($detailName, (string) $name, $childKey)
            );
        }
    }

    /**
     * Itens da Lista de itens da linha sem caminho de arquivo que não é deles
     * (fw#536): a célula de arquivo só fica com o caminho que algum item desta
     * mesma linha já guardava no banco; outro caminho chega vazio. O nome do
     * arquivo recém-escolhido (sem pasta) passa, como na lista de primeiro nível.
     *
     * @param  array<string,mixed>       $meta  o que a tela declarou (estado)
     * @param  list<array<string,mixed>> $items
     * @return list<array<string,mixed>>
     */
    private function _withoutForeignNestedPaths(array $meta, array $items, mixed $childKey, string $label): array
    {
        $saved = [];   // coluna => caminho => 1
        try {
            $cls = \Mad\Form\ModelOptionsLoader::resolveModelClass((string) $meta['m']);
            foreach ($cls::query()->where((string) $meta['f'], '=', $childKey)->get() as $row) {
                foreach (array_keys((array) $meta['fc']) as $column) {
                    foreach (self::_cellPaths($row->getAttribute($column)) as $path) {
                        $saved[$column][$path] = 1;
                    }
                }
            }
        } catch (\Throwable) {
            $saved = [];   // sem leitura, nenhum caminho do navegador é confiável
        }

        $refused = [];
        foreach ($items as $i => $item) {
            foreach ((array) $meta['fc'] as $column => $kind) {
                if (!array_key_exists($column, $item) || !is_string($item[$column]) || trim($item[$column]) === '') {
                    continue;
                }
                $kept = [];
                $drop = false;
                foreach (self::_cellPaths($item[$column]) as $path) {
                    if (!self::_pathLike($path) || isset($saved[$column][$path])) {
                        $kept[] = $path;
                    } else {
                        $drop = true;
                    }
                }
                if ($drop) {
                    $items[$i][$column] = $kind === 'm' ? implode(',', $kept) : '';
                    $refused[$column]   = true;
                }
            }
        }
        if ($refused) {
            ksort($refused);
            $this->_refused['[' . $label . ']'] = 'algum item chegou com um caminho de arquivo que não é dele ('
                . implode(', ', array_keys($refused)) . '); a coluna foi esvaziada nesses itens';
        }

        return $items;
    }

    /** Caminhos de uma célula de arquivo: um só, ou a lista por vírgula (vários arquivos). @return list<string> */
    private static function _cellPaths(mixed $value): array
    {
        if (!is_string($value) || trim($value) === '') {
            return [];
        }
        if (str_starts_with(trim($value), 'data:')) {
            return [trim($value)];
        }

        return array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $p): bool => $p !== ''));
    }

    /**
     * Linhas do detalhe `$detailName` vão ser apagadas: os itens das Listas de
     * itens delas saem antes (fw#251).
     *
     * @param array<string,array<string,mixed>> $nestedMeta
     * @param list<int|string>                  $rowKeys
     */
    private function _deleteNestedOf(array $nestedMeta, string $detailName, array $rowKeys): void
    {
        foreach ($nestedMeta as $name => $meta) {
            if (!is_array($meta) || empty($meta['m']) || empty($meta['f'])) {
                continue;
            }
            $cls = \Mad\Form\ModelOptionsLoader::resolveModelClass((string) $meta['m']);
            $fileCols = is_array($meta['fc'] ?? null) ? $meta['fc'] : [];
            foreach (array_chunk($rowKeys, 200) as $chunk) {
                foreach ($cls::query()->whereIn((string) $meta['f'], $chunk)->get() as $item) {
                    $this->_deleteRowWithFiles($item, $fileCols);
                }
            }
            foreach ($rowKeys as $rowKey) {
                unset($this->_known[self::_nestedKnownName($detailName, (string) $name, $rowKey)]);
            }
        }
    }

    /**
     * Uma Lista de itens / Detail Form foi desenhada: as colunas que ela tem
     * (grade + editor), o Model e a chave estrangeira com que grava sozinha.
     *
     * @internal chamado por MadFormRegistry (registerFieldList / registerDetailForm / registerDetailEditorFields)
     *
     * @param list<string> $columns
     */
    public function declareDetail(string $name, array $columns, string $model = '', string $foreignKey = ''): void
    {
        if ($name === '' || $this->_openedBefore) {
            return;
        }
        $this->_openDeclared();

        $shown = [];
        foreach ($columns as $column) {
            if (is_string($column) && $column !== '') {
                $shown[$column] = 1;
            }
        }
        $html = [];   // colunas da linha que o editor desenha com Editor HTML
        foreach ($this->_editorFields[$name] ?? [] as $field => $kind) {
            $shown[(string) $field] = 1;
            if ($kind === 2) {
                $html[(string) $field] = 1;
            }
        }

        $before = $this->_known[self::DECLARED]['d'][$name] ?? [];

        // Listas de itens da LINHA (fw#251): Model, chave e colunas com que o
        // Salvar grava os itens de cada linha — ver declareNestedList(). O
        // editor desenhado neste render decide; sem ele, vale o que já estava.
        $nested = array_key_exists($name, $this->_nestedLists)
            ? $this->_nestedLists[$name]
            : (is_array($before['n'] ?? null) ? $before['n'] : []);
        foreach (array_keys($nested) as $nestedName) {
            // A linha a leva na chave com o nome da lista.
            $shown[(string) $nestedName] = 1;
        }

        $entry  = ['c' => $shown];
        if ($nested) {
            $entry['n'] = $nested;
        }
        if ($html) {
            $entry['z'] = $html;
        }
        if ($model !== '') {
            $entry['m'] = $model;
        }
        if ($foreignKey !== '') {
            $entry['f'] = $foreignKey;
        }

        // Chave da linha: a do Model do detalhe; na lista gravada à mão, a que
        // o loadDetailRows() informou — ou a que já estava anotada.
        $pk = $this->_detailKeyHints[$name] ?? (is_string($before['pk'] ?? null) ? $before['pk'] : '');
        if ($model !== '') {
            try {
                $cls = \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
                $pk  = (string) (new $cls())->getKeyName();
            } catch (\Throwable $e) {
                // Model que não resolve: fica a chave anotada (ou `id`).
            }
        }
        if ($pk !== '' && $pk !== 'id') {
            $entry['pk'] = $pk;
        }
        // O que já foi entregue ao navegador continua valendo até a próxima entrega.
        if (is_array($before['s'] ?? null)) {
            $entry['s'] = $before['s'];
        }
        // Como o detalhe trata os arquivos das linhas (declareDetailFiles).
        if (is_array($before['fp'] ?? null)) {
            $entry['fp'] = $before['fp'];
        }
        if (is_string($before['fpd'] ?? null)) {
            $entry['fpd'] = $before['fpd'];
        }
        // As colunas de arquivo e os caminhos entregues nelas (fw#533).
        foreach (['fc', 'fd'] as $part) {
            if (is_array($before[$part] ?? null)) {
                $entry[$part] = $before[$part];
            }
        }
        // Colunas em que o usuário DIGITA: no Detail Form, os campos do editor
        // (a grade só exibe); na Lista de itens quem diz é a view — ver
        // detailTypedColumns().
        if (!empty($this->_editorFields[$name])) {
            $entry['t'] = array_fill_keys(array_map('strval', array_keys($this->_editorFields[$name])), 1);
        } elseif (is_array($before['t'] ?? null)) {
            $entry['t'] = $before['t'];
            if (is_string($before['tl'] ?? null)) {
                $entry['tl'] = $before['tl'];
            }
        }
        // Seleção múltipla por vírgula e Imagem sem `storage` do editor: o que
        // o Salvar confere na coluna da LINHA (a fonte das opções, os limites
        // da imagem), como no formulário principal — ver _guardRowEditorFields().
        foreach (['q' => $this->_editorSources[$name] ?? null, 'i' => $this->_editorImages[$name] ?? null] as $kind => $drawn) {
            if (!empty($this->_editorFields[$name])) {
                $drawn = array_intersect_key((array) $drawn, $this->_editorFields[$name]);
                if ($drawn !== []) {
                    $entry[$kind] = $drawn;
                }
            } elseif (is_array($before[$kind] ?? null)) {
                $entry[$kind] = $before[$kind];
            }
        }

        $this->_known[self::DECLARED]['d'][$name] = $entry;
    }

    /**
     * As colunas de ARQUIVO das linhas de `$name` (Lista de itens / Detail
     * Form) como este render as desenhou: armazenamento, pasta, coluna do nome
     * e, na coluna Arquivos, a tabela dos arquivos. `$columns` vazio = o
     * detalhe não tem coluna de arquivo.
     *
     * Essas definições viajam no formulário `__mad_form`, que o navegador
     * devolve; aqui fica a impressão digital delas (`fp`), e o Salvar só grava
     * as linhas quando o formulário recebido as descreve igual — ver
     * _autoSaveDetails(). Guarda as últimas formas (pasta calculada a cada
     * render, por exemplo), como declareWrites().
     *
     * @internal chamado por MadFormRegistry::registerDetailFileColumns()
     *
     * @param array<string, array<string,mixed>> $columns
     */
    public function declareDetailFiles(string $name, array $columns): void
    {
        if ($name === '' || $this->_openedBefore || !isset($this->_known[self::DECLARED]['d'][$name])) {
            return;
        }
        $print  = MadUploadRules::detailFilesPrint($columns);
        $prints = (array) ($this->_known[self::DECLARED]['d'][$name]['fp'] ?? []);
        unset($prints[$print]);
        $prints[$print] = 1;
        $this->_known[self::DECLARED]['d'][$name]['fp'] = array_slice($prints, -self::WRITE_PRINTS, null, true);
        // As colunas cujo valor é o CAMINHO do arquivo (arquivo único e vários
        // arquivos na própria linha): o navegador não troca esse caminho por
        // outro (fw#533 — ver takeRowsFromBrowser). A coluna Arquivos (tabela
        // neta) não guarda caminho na linha.
        $paths = [];
        foreach ($columns as $column => $meta) {
            if (is_array($meta) && ($meta['kind'] ?? '') !== 'grandchild') {
                $paths[(string) $column] = (($meta['kind'] ?? '') === 'multifile' || !empty($meta['multi'])) ? 'm' : 'f';
            }
        }
        if ($paths) {
            $this->_known[self::DECLARED]['d'][$name]['fc'] = $paths;
        } else {
            unset($this->_known[self::DECLARED]['d'][$name]['fc']);
        }
        // A forma do render que o navegador recebe fica guardada à parte (`fpd`,
        // em renderDelivered): passadas mais de WRITE_PRINTS ações cujo HTML foi
        // descartado, ela já teria saído da lista acima.
        $this->_renderingDetailFiles[$name] = $print;
    }

    /**
     * As ações da linha de um Detail Form que só valem em algumas linhas
     * (`when-*`, `display-condition`, `disabled-*`), por método — só os métodos
     * que NENHUMA ação sem condição chama. Ficam no estado cifrado (`da`), para
     * a tela reconferir a linha antes de rodar a ação (fw#363).
     *
     * @internal chamado pela view do framework (detail-form)
     *
     * @param array<string, list<array<string,mixed>>> $byMethod método => condições de cada ação
     */
    public function declareDetailActions(string $name, array $byMethod, string $model = '', string $foreignKey = ''): void
    {
        if ($name === '' || $this->_openedBefore) {
            return;
        }
        if ($byMethod === []) {
            unset($this->_known[self::DECLARED]['da'][$name]);

            return;
        }
        $this->_openDeclared();
        $this->_known[self::DECLARED]['da'][$name] = ['a' => $byMethod, 'm' => $model, 'f' => $foreignKey];
    }

    /**
     * "Visível para" do Editar e do Remover padrão das linhas de um Detail Form
     * (fórum #526): a regra de cada um (`['g' => grupos, 'u' => logins]`, null =
     * sem restrição). Fica no estado cifrado (`dv`); o Salvar decide de novo,
     * para quem salva, em detailRowLocks().
     *
     * @internal chamado pela view do framework (detail-form)
     *
     * @param array{g: list<string>, u: list<string>}|null $edit
     * @param array{g: list<string>, u: list<string>}|null $remove
     */
    public function declareDetailRowAudience(string $name, ?array $edit, ?array $remove): void
    {
        if ($name === '' || $this->_openedBefore) {
            return;
        }
        if ($edit === null && $remove === null) {
            unset($this->_known[self::DECLARED]['dv'][$name]);

            return;
        }
        $this->_openDeclared();
        $this->_known[self::DECLARED]['dv'][$name] = array_filter(['e' => $edit, 'r' => $remove], static fn ($v): bool => $v !== null);
    }

    /**
     * O usuário logado está fora do "Visível para" do Editar (`edit`) ou do
     * Remover (`remove`) das linhas do detalhe `$name`? true = travado: o
     * Salvar não grava a alteração (ou a remoção) de linha já gravada. Sem
     * regra anotada, nada fica travado.
     *
     * @return array{edit: bool, remove: bool}
     */
    public function detailRowLocks(string $name): array
    {
        $rules  = $this->_known[self::DECLARED]['dv'][$name] ?? null;
        $locked = static function (mixed $rule): bool {
            if (!is_array($rule)) {
                return false;
            }
            $rule = \Mad\Security\VisibleFor::rule($rule['g'] ?? [], $rule['u'] ?? []);

            return $rule !== null && !\Mad\Security\VisibleFor::allows($rule['g'], $rule['u']);
        };

        return [
            'edit'   => is_array($rules) && $locked($rules['e'] ?? null),
            'remove' => is_array($rules) && $locked($rules['r'] ?? null),
        ];
    }

    /**
     * "Visível para" das colunas do detalhe `$name` (fórum #545). Anota, no
     * estado cifrado, a regra de cada coluna restrita e as chaves da linha que
     * ela lê (ver detailColumnKeys()), e as chaves das colunas sem regra. Quem
     * não está liberado não recebe o valor (view, estado, respostas) e o
     * Salvar ignora o que chegar nele: ver deniedDetailKeys(). Sem coluna
     * restrita, nada fica anotado e as linhas seguem como sempre.
     *
     * @internal chamado pela view do framework (detail-form)
     *
     * @param list<array{k: list<string>, r: array{g: list<string>, u: list<string>}|null}> $columns
     */
    public function declareDetailColumnAudience(string $name, array $columns): void
    {
        if ($name === '' || $this->_openedBefore) {
            return;
        }
        $restricted = [];
        $open       = [];
        foreach ($columns as $column) {
            $keys = array_values(array_filter(
                array_map('strval', (array) ($column['k'] ?? [])),
                static fn (string $k): bool => $k !== '',
            ));
            if ($keys === []) {
                continue;
            }
            $rule = is_array($column['r'] ?? null)
                ? \Mad\Security\VisibleFor::rule($column['r']['g'] ?? [], $column['r']['u'] ?? [])
                : null;
            if ($rule === null) {
                foreach ($keys as $key) {
                    $open[$key] = 1;
                }
                continue;
            }
            $restricted[] = ['k' => $keys, 'r' => $rule];
        }
        if ($restricted === []) {
            unset($this->_known[self::DECLARED]['dk'][$name]);

            return;
        }
        $this->_openDeclared();
        $this->_known[self::DECLARED]['dk'][$name] = ['c' => $restricted, 'o' => $open];
    }

    /**
     * As chaves da linha do detalhe `$name` que o usuário LOGADO não pode
     * receber nem gravar: as das colunas cujo "Visível para" o nega, menos as
     * que outra coluna, sem regra ou liberada, também mostra. A regra vem do
     * estado cifrado (nunca do navegador) e é reavaliada a cada requisição.
     *
     * @return array<string,true>
     */
    public function deniedDetailKeys(string $name): array
    {
        $entry = $this->_known[self::DECLARED]['dk'][$name] ?? null;
        if (!is_array($entry) || !is_array($entry['c'] ?? null)) {
            return [];
        }
        $allowed = (array) ($entry['o'] ?? []);
        $denied  = [];
        foreach ($entry['c'] as $column) {
            $rule = is_array($column['r'] ?? null)
                ? \Mad\Security\VisibleFor::rule($column['r']['g'] ?? [], $column['r']['u'] ?? [])
                : null;
            $ok = $rule === null || \Mad\Security\VisibleFor::allows($rule['g'], $rule['u']);
            foreach ((array) ($column['k'] ?? []) as $key) {
                if ($ok) {
                    $allowed[(string) $key] = 1;
                } else {
                    $denied[(string) $key] = true;
                }
            }
        }

        return array_diff_key($denied, $allowed);
    }

    /**
     * As chaves que uma coluna do detalhe lê da linha: o próprio `field`
     * (a chave em que o servidor monta o template, a chain ou o campo simples)
     * e cada `{campo}` simples do template. O campo de outra tabela
     * (`{produto->nome}`) não leva a chave estrangeira: ela é da linha.
     *
     * @internal usado pela view do framework (detail-form)
     *
     * @return list<string>
     */
    public static function detailColumnKeys(string $field): array
    {
        $field = trim($field);
        if ($field === '') {
            return [];
        }
        $keys = [$field => true];
        if (preg_match_all('/\{([^{}]+)\}/', $field, $m)) {
            foreach ($m[1] as $token) {
                $token = trim($token);
                if ($token !== '' && !str_contains($token, '->')) {
                    $keys[$token] = true;
                }
            }
        }

        return array_keys($keys);
    }

    /**
     * Tira de cada linha as chaves `$keys` — e o que a linha carrega derivado
     * delas: a célula formatada no servidor (`__fmt`) e o valor do destaque
     * (`__hlv:<campo>`).
     *
     * @internal usado pela view do framework (detail-form)
     *
     * @param  array<int|string,mixed> $rows
     * @param  array<string,mixed>     $keys
     * @return array<int|string,mixed>
     */
    public static function withoutDetailKeys(array $rows, array $keys): array
    {
        if ($keys === []) {
            return $rows;
        }
        foreach ($rows as $i => $row) {
            if (!is_array($row)) {
                continue;
            }
            foreach (array_keys($keys) as $key) {
                unset($row[$key], $row['__hlv:' . $key]);
                if (is_array($row['__fmt'] ?? null)) {
                    unset($row['__fmt'][$key]);
                }
            }
            $rows[$i] = $row;
        }

        return $rows;
    }

    /**
     * As listas de detalhe de `$fields` sem as chaves que o usuário logado
     * não pode receber (deniedDetailKeys): o estado da tela não as leva, nem
     * cifrado.
     *
     * @param  array<string,mixed> $fields
     * @return array<string,mixed>
     */
    private function _withoutDeniedDetailKeys(array $fields): array
    {
        foreach ((array) ($this->_known[self::DECLARED]['dk'] ?? []) as $name => $_) {
            if (is_array($fields[$name] ?? null)) {
                $fields[$name] = self::withoutDetailKeys($fields[$name], $this->deniedDetailKeys((string) $name));
            }
        }

        return $fields;
    }

    /**
     * As chaves de linha que ESTA tela recebeu para a lista, sob este pai (a base
     * que o `loadDetailRows()` entregou e o render confirmou). Null quando a tela
     * não tem base para a lista: o gravador então segue como sempre.
     *
     * Quem decide o que é órfão é esta base: a linha que outra aba incluiu depois
     * de a tela abrir não está nela, e por isso não sai no Salvar desta (fw#691 D5).
     *
     * @internal chamado por MadFieldListTrait::saveDetailItems()
     *
     * @return array<int|string,string>|null chave => __id da linha
     */
    public function handDetailBaseline(?string $name, string $model, string $foreignKey, mixed $parentId): ?array
    {
        if ($name !== null && $name !== '') {
            return $this->_knownFor($name, $parentId);
        }
        $ref = self::_handRef($model, $foreignKey);
        foreach ($this->_known as $candidate => $entry) {
            if (is_array($entry) && ($entry['w'] ?? null) === $ref && (string) ($entry['p'] ?? '') === (string) $parentId) {
                return $this->_knownFor((string) $candidate, $parentId);
            }
        }

        return null;
    }

    /**
     * As travas do Editar/Remover (detailRowLocks) da lista gravada à mão com
     * `saveDetailItems()`: pelo nome dela ou, sem nome, pela lista que o
     * `loadDetailRows()` carregou com este model e esta chave sob este pai.
     *
     * @internal chamado por MadFieldListTrait::saveDetailItems()
     *
     * @return array{name: string, edit: bool, remove: bool}
     */
    public function handDetailRowLocks(?string $name, string $model, string $foreignKey, mixed $parentId): array
    {
        if ($name === null || $name === '') {
            $name = '';
            $ref  = self::_handRef($model, $foreignKey);
            foreach ($this->_known as $candidate => $entry) {
                if (is_array($entry) && ($entry['w'] ?? null) === $ref && (string) ($entry['p'] ?? '') === (string) $parentId) {
                    $name = (string) $candidate;
                    break;
                }
            }
        }

        return ['name' => $name] + ($name !== '' ? $this->detailRowLocks($name) : ['edit' => false, 'remove' => false]);
    }

    /**
     * O Salvar deixou de gravar, em `$name`, a alteração ou a remoção de
     * linhas que o "Visível para" do Editar/Remover não libera para quem
     * salvou. Vai para o log e para o aviso da resposta.
     *
     * @internal também chamado por MadFieldListTrait::saveDetailItems()
     *
     * @param list<int|string> $edited chaves das linhas cuja alteração não foi gravada
     * @param list<int|string> $removed chaves das linhas cuja remoção não foi gravada
     */
    public function noteLockedDetailRows(string $name, array $edited, array $removed): void
    {
        if ($edited === [] && $removed === []) {
            return;
        }
        $keys = static fn (array $k): string => implode(', ', array_map(
            static fn ($v): string => preg_replace('/[^A-Za-z0-9_\-.:*]/', '?', substr((string) $v, 0, 64)),
            array_slice($k, 0, 20)
        ));
        $why = [];
        if ($edited) {
            $why[] = 'alteração das linhas ' . $keys($edited);
        }
        if ($removed) {
            $why[] = 'remoção das linhas ' . $keys($removed);
        }
        $this->_refused['[' . $name . ']'] = implode(' e ', $why) . ' não gravada: o "Visível para" do '
            . ($edited && $removed ? 'Editar e do Remover' : ($edited ? 'Editar' : 'Remover'))
            . ' do detalhe não inclui quem salvou';
        $this->_goneNotice['locked'] = true;
    }

    /**
     * Botão da tela com `deny-condition` (fw#636): o motivo que ele mostrou no
     * último desenho, por método do clique. Fica no estado cifrado (`bd`), e a
     * tela recusa a chamada desse método enquanto houver motivo — quem tira o
     * `aria-disabled` pelo DevTools não executa a ação. Motivo vazio solta.
     *
     * @internal chamado pela view do framework (btn)
     */
    public function declareButtonDeny(string $method, string $reason): void
    {
        if ($method === '' || $this->_openedBefore) {
            return;
        }
        if ($reason === '') {
            if (isset($this->_known[self::DECLARED]['bd'][$method])) {
                unset($this->_known[self::DECLARED]['bd'][$method]);
            }

            return;
        }
        $this->_openDeclared();
        $this->_known[self::DECLARED]['bd'][$method] = $reason;
    }

    /**
     * Condição `visible-when` do botão que chama `$method`, quando o servidor
     * a decidiu falsa com CERTEZA (nenhum campo dela é editável na tela). A
     * chamada do método é reavaliada com os valores da tela na hora
     * (MadComponent::_buttonDenyRefusal). '' tira a anotação.
     *
     * @internal chamado pelo MadComponent ao fechar o desenho
     */
    public function declareButtonWhen(string $method, string $expr): void
    {
        if ($method === '' || $this->_openedBefore) {
            return;
        }
        if ($expr === '') {
            if (isset($this->_known[self::DECLARED]['bw'][$method])) {
                unset($this->_known[self::DECLARED]['bw'][$method]);
            }

            return;
        }
        $this->_openDeclared();
        $this->_known[self::DECLARED]['bw'][$method] = $expr;
    }

    /** A condição anotada por declareButtonWhen() para `$method`, ou ''. */
    public function buttonWhenFor(string $method): string
    {
        $expr = $this->_known[self::DECLARED]['bw'][$method] ?? '';

        return is_string($expr) ? $expr : '';
    }

    /** O motivo da recusa do botão que chama `$method` (declareButtonDeny), ou ''. */
    public function buttonDenyFor(string $method): string
    {
        $reason = $this->_known[self::DECLARED]['bd'][$method] ?? '';

        return is_string($reason) ? $reason : '';
    }

    /**
     * Os Detail Forms desta tela com ação de linha condicionada que chama
     * `$method` — ver declareDetailActions().
     *
     * @return array<string, array{a: list<array<string,mixed>>, m: string, f: string}> detail => ações e o Model/FK dele
     */
    public function detailActionsCalling(string $method): array
    {
        $out = [];
        foreach ((array) ($this->_known[self::DECLARED]['da'] ?? []) as $name => $entry) {
            if (is_array($entry) && is_array($entry['a'][$method] ?? null)) {
                $out[(string) $name] = [
                    'a' => $entry['a'][$method],
                    'm' => (string) ($entry['m'] ?? ''),
                    'f' => (string) ($entry['f'] ?? ''),
                ];
            }
        }

        return $out;
    }

    /** @internal a chave da linha de uma lista carregada à mão (MadFieldListTrait::loadDetailRows) */
    public function noteDetailKey(string $name, string $keyName): void
    {
        if ($name === '' || $keyName === '') {
            return;
        }
        $this->_detailKeyHints[$name] = $keyName;
        if (isset($this->_known[self::DECLARED]['d'][$name])) {
            if ($keyName === 'id') {
                unset($this->_known[self::DECLARED]['d'][$name]['pk']);
            } else {
                $this->_known[self::DECLARED]['d'][$name]['pk'] = $keyName;
            }
        }
    }

    /**
     * O render em curso desenhou `$html` DENTRO da tela, mas fora deste
     * formulário: o editor de um detail-form (os campos são colunas da linha e
     * não vão em `mad_model`) ou uma tela embutida (o formulário é o dela). As
     * ligações que aparecem ali não declaram campo deste formulário.
     *
     * @internal chamado pelo Blade do detail-form e por MadComponent::_wrapRenderedHtml()
     */
    public function skipInScan(string $html): void
    {
        foreach (self::_boundIn($html) as $kind => $names) {
            foreach ($names as $name => $times) {
                $this->_scanSkip[$kind][$name] = ($this->_scanSkip[$kind][$name] ?? 0) + $times;
            }
        }
    }

    /**
     * O servidor desenhou `$html` para esta tela (o render, ou um trecho que a
     * resposta de uma ação leva): o campo HTML escrito à mão que está ligado ao
     * formulário (`mad:model`, `mad:click="$set(...)"`) e a lista escrita à mão
     * passam a ser da tela. Só acrescenta — o campo que um render desenhou
     * continua declarado.
     *
     * @internal chamado por MadComponent (render e resposta das ações)
     *
     * @param bool $render é o HTML do render da tela (consome o que o render marcou com skipInScan)
     */
    public function declareFromHtml(string $html, bool $render = true): void
    {
        $skip = ['fields' => [], 'lists' => []];
        if ($render) {
            $skip = $this->_scanSkip;
            $this->_scanSkip     = ['fields' => [], 'lists' => []];
            $this->_editorFields  = [];
            $this->_editorSources = [];
            $this->_editorImages  = [];
            $this->_editorScope   = null;
            $this->_nestedLists   = [];
        }
        if ($this->_openedBefore) {
            return;
        }
        // Mesmo sem nada ligado: a tela foi desenhada por esta versão, e é a
        // partir daqui que o formulário confere o que chega do navegador.
        $this->_openDeclared();

        $bound   = self::_boundIn($html);
        $foreign = [];   // ligado na tela, mas não a este formulário
        foreach ($bound['fields'] as $name => $times) {
            if ($times > ($skip['fields'][$name] ?? 0)) {
                $this->_known[self::DECLARED]['k'][$name] ??= 1;
            } elseif (!isset($this->_known[self::DECLARED]['k'][$name])) {
                $foreign[$name] = 1;
            }
        }
        // O que a tela desenha dentro de OUTRA tela embutida nela: o navegador
        // antigo (ou o onChange de uma Lista de itens) manda junto, e não é
        // tentativa de ninguém — ver takesFromBrowser().
        if ($render) {
            if ($foreign) {
                $this->_known[self::DECLARED]['x'] = $foreign;
            } else {
                unset($this->_known[self::DECLARED]['x']);
            }
        }
        // Lista escrita à mão (sem a tag): as linhas chegam como sempre. A que
        // tem a tag já está em `d`, com as colunas.
        foreach ($bound['lists'] as $name => $times) {
            if ($times > ($skip['lists'][$name] ?? 0) && !isset($this->_known[self::DECLARED]['d'][$name])) {
                $this->_known[self::DECLARED]['l'][$name] = 1;
            }
        }
    }

    /**
     * O que um HTML liga ao formulário — o que o navegador vai mandar por
     * causa dele: `data-mad-model` / `data-mad-model-live` (a forma em que
     * `mad:model` chega ao HTML), as chaves de `mad:click="$set(...)"` e os
     * contêineres de lista (`data-mad-fl-name` / `data-mad-df-name`).
     *
     * @return array{fields: array<string,int>, lists: array<string,int>} nome => quantas vezes
     */
    private static function _boundIn(string $html): array
    {
        $found = ['fields' => [], 'lists' => []];
        if ($html === '' || !str_contains($html, 'data-mad-')) {
            return $found;
        }
        // Só a MARCAÇÃO conta. Dentro de um <script> o texto vem de dados (um
        // JSON com o que o usuário digitou): uma Observação com
        // `data-mad-model='saldo'` escrito nela não pode declarar campo.
        $html = self::_withoutScripts($html);

        $add = static function (string $kind, string $name) use (&$found): void {
            $name = trim(html_entity_decode($name, ENT_QUOTES));
            if ($name === '' || strlen($name) > 190) {
                return;
            }
            $found[$kind][$name] = ($found[$kind][$name] ?? 0) + 1;
            // "form.campo": no formulário o campo é o que vem depois do ponto.
            if ($kind === 'fields' && str_contains($name, '.')) {
                $field = substr($name, strpos($name, '.') + 1);
                if ($field !== '') {
                    $found[$kind][$field] = ($found[$kind][$field] ?? 0) + 1;
                }
            }
        };

        if (str_contains($html, 'data-mad-model')
            && preg_match_all('/(?<![:\w-])data-mad-model(?:-live)?\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/', $html, $all, PREG_SET_ORDER)) {
            foreach ($all as $m) {
                $add('fields', ($m[1] ?? '') !== '' ? $m[1] : ($m[2] ?? ''));
            }
        }

        // mad:click="$set('campo', valor)" / "$set({'a': 1, 'b': 2})"
        if (str_contains($html, '$set')
            && preg_match_all('/(?<![:\w-])data-mad-click\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/', $html, $all, PREG_SET_ORDER)) {
            foreach ($all as $m) {
                $raw = html_entity_decode(($m[1] ?? '') !== '' ? $m[1] : ($m[2] ?? ''), ENT_QUOTES);
                if (!preg_match('/^\s*\$set\s*\(\s*(.+)\)\s*$/s', $raw, $call)) {
                    continue;
                }
                $args = ltrim($call[1]);
                if ($args !== '' && $args[0] === '{') {
                    if (preg_match_all('/[{,]\s*["\']([^"\']+)["\']\s*:/', $args, $keys)) {
                        foreach ($keys[1] as $key) {
                            $add('fields', $key);
                        }
                    }
                } elseif (preg_match('/^["\']([^"\']+)["\']/', $args, $key)) {
                    $add('fields', $key[1]);
                }
            }
        }

        if ((str_contains($html, 'data-mad-fl-name') || str_contains($html, 'data-mad-df-name'))
            && preg_match_all('/(?<![:\w-])data-mad-(?:fl|df)-name\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/', $html, $all, PREG_SET_ORDER)) {
            foreach ($all as $m) {
                $add('lists', ($m[1] ?? '') !== '' ? $m[1] : ($m[2] ?? ''));
            }
        }

        return $found;
    }

    /** `$html` sem os blocos `<script>` (busca linear: um bloco grande não esbarra em limite de expressão regular). */
    private static function _withoutScripts(string $html): string
    {
        if (stripos($html, '<script') === false) {
            return $html;
        }

        $out = '';
        $pos = 0;
        while (($start = stripos($html, '<script', $pos)) !== false) {
            $out .= substr($html, $pos, $start - $pos);
            $end = stripos($html, '</script', $start);
            if ($end === false) {
                return $out;   // script sem fim: o resto não é marcação
            }
            $close = strpos($html, '>', $end);
            $pos   = $close === false ? strlen($html) : $close + 1;
        }

        return $out . substr($html, $pos);
    }

    /**
     * O navegador mandou `$field` em `mad_model`: o formulário aceita?
     *
     * Aceita o que a tela declarou. A tela aberta antes desta versão (sem a
     * anotação) aceita como sempre aceitou.
     *
     * @internal chamado por MadComponent::_applyModelValues()
     */
    public function takesFromBrowser(string $field, mixed $value = null): bool
    {
        // "Visível para" (fórum #346): o bloco não foi desenhado para este
        // usuário — vale mesmo na tela aberta antes desta versão.
        if ($this->isDenied($field)) {
            $this->_refused[$field] = 'o campo é de um bloco que o usuário não vê (Visível para)';

            return false;
        }
        // "Somente leitura para" (fórum #496): o campo está na tela, desabilitado,
        // e o navegador manda o valor dele junto com os outros — recusado calado.
        // No cadastro novo, só o "Valor padrão" da tag passa.
        if ($this->isReadonlyFor($field)) {
            return $this->_takesLockedDefault($field, $value);
        }
        if (!$this->declares() || isset($this->_known[self::DECLARED]['k'][$field])) {
            // Caminho de arquivo que o campo não tem (fw#533): descartado.
            $refusal = $this->_fileValueRefusal($field, $value);
            if ($refusal !== null) {
                $this->_refused[$field] = $refusal;

                return false;
            }
            $this->noteBrowserValue($field, $value);

            return true;
        }

        // Recusado. O aviso no log é para o que mudaria alguma coisa: valor
        // igual ao que o formulário já tem passa calado, e também o campo
        // VAZIO que a tela desenha em outro lugar — o editor de um detalhe,
        // uma tela embutida —, que o onChange de uma Lista de itens (e o
        // JavaScript de versões anteriores) manda junto dos campos da tela.
        $elsewhere = $this->drawnElsewhere($field);
        $empty = $value === null || $value === '' || $value === [];
        $same  = array_key_exists($field, $this->fields)
            && (is_scalar($value) || $value === null)
            && (is_scalar($this->fields[$field]) || $this->fields[$field] === null)
            && (string) $value === (string) $this->fields[$field];
        if ($same || ($elsewhere !== null && $empty)) {
            return false;
        }

        $why = isset($this->_known[self::LOADED]['k'][$field])
            ? 'é coluna do registro aberto e a tela não tem campo para ela'
            : 'a tela não declara este campo';
        if ($elsewhere !== null) {
            $why .= '; em ' . $elsewhere . ' existe um campo com este nome, que não é do registro desta tela';
        }
        $this->_refused[$field] = $why;

        return false;
    }

    // ── Escolha do navegador em campo de um valor sobre tabela (fw#531) ─────
    //
    // O número que um combo, uma busca única ou um rádio sobre tabela manda é
    // dado do navegador: trocado na requisição, apontava para o paciente de
    // outra empresa ou para o profissional que o filtro esconde. O Salvar
    // confere o que vai para a coluna do registro (_guardSingleSource), e o
    // Model confere a chave em todo save (ScopedReferences) — mas a tela que
    // grava por conta própria (`DB::table()->insert()`, query builder,
    // `saveQuietly()`) passava pelos dois sem conferência nenhuma.
    //
    // Por isso a escolha que CHEGA do navegador fica anotada no estado da tela
    // (`qp`: campo => impressão do valor) e é conferida na lista do campo
    // quando o código da tela LÊ o formulário: getData(), getDataRaw(),
    // get() do campo, validate(), fillRecord()/save(). Fora da lista: erro no
    // campo, antes de o valor chegar ao código. Na lista: sai da anotação.
    //
    // Fica anotado até ser lido — também quando a ação que o recebeu não lê o
    // formulário: a ação seguinte o confere. Valor igual ao que o formulário
    // já tinha (o que veio do registro, o que o código pôs) não é escolha nova.

    /**
     * O navegador mandou `$value` para `$field`. Campo de um valor sobre
     * tabela com valor novo: fica anotado para a conferência na leitura.
     *
     * @internal chamado por takesFromBrowser() e MadComponent (campo homônimo de propriedade pública)
     */
    public function noteBrowserValue(string $field, mixed $value): void
    {
        $source = $this->_known[self::DECLARED]['q'][$field] ?? null;
        if (!is_array($source) || empty($source['one'])) {
            return;
        }
        if (!is_scalar($value) || is_bool($value) || trim((string) $value) === '') {
            $this->_dropBrowserChoice($field); // limpou o campo: nada a conferir

            return;
        }
        $current = $this->fields[$field] ?? null;
        if (is_scalar($current) && !is_bool($current) && (string) $current === (string) $value) {
            return;
        }
        $this->_known[self::DECLARED]['qp'][$field] = self::_fingerprint((string) $value);
    }

    /**
     * A resposta da ação troca as opções de um campo direto no navegador —
     * `reloadCombo()`, `reloadRadio()`, `addComboOption()` —, sem passar pelo
     * `setItems()`: a escolha de um valor passa a ser conferida também nelas
     * (`qr`, à parte da anotação da tag, que o redesenho refaz).
     *
     * @internal chamado por MadComponentHandler com as ops da resposta
     *
     * @param list<array<string,mixed>> $ops
     */
    public function optionsSentToBrowser(array $ops): void
    {
        foreach ($ops as $op) {
            $kind = is_array($op) ? (string) ($op['op'] ?? '') : '';
            if ($kind === 'reload_checklist' && is_array($op['items'] ?? null)) {
                $this->_checklistsSent[(string) ($op['name'] ?? '')] = ['sent' => $op['items'], 'marks' => empty($op['keep_marks'])];
                continue;
            }
            if ($kind !== 'reload_combo' && $kind !== 'reload_radio' && $kind !== 'combo_add_option') {
                continue;
            }
            $name  = (string) preg_replace('/\[\]$/', '', (string) ($op['name'] ?? ''));
            $entry = $this->_known[self::DECLARED]['q'][$name] ?? null;
            if (!is_array($entry) || empty($entry['one'])) {
                continue;
            }
            if ($kind === 'combo_add_option') {
                $sent = (array) ($this->_known[self::DECLARED]['qr'][$name] ?? []);
                $keys = [...array_values((array) ($sent['o'] ?? [])), $op['value'] ?? null];
                $prints = array_values((array) ($sent['oh'] ?? []));
            } else {
                $keys   = array_map(static fn ($item) => is_array($item) ? ($item['value'] ?? null) : null, (array) ($op['items'] ?? []));
                $prints = [];
            }
            $shown = self::_offeredEntry($keys);
            if ($prints !== []) {
                $shown['oh'] = [...$prints, ...(array) ($shown['oh'] ?? [])];
            }
            $this->_known[self::DECLARED]['qr'][$name] = $shown;
        }
    }

    /** O código atribuiu `$field`: o valor deixou de ser escolha do navegador. */
    private function _dropBrowserChoice(string $field): void
    {
        if (!isset($this->_known[self::DECLARED]['qp'][$field])) {
            return;
        }
        unset($this->_known[self::DECLARED]['qp'][$field]);
        if ($this->_known[self::DECLARED]['qp'] === []) {
            unset($this->_known[self::DECLARED]['qp']);
        }
    }

    /**
     * Confere as escolhas anotadas (todas, ou só a de `$only`) antes de o
     * código da tela ler o formulário.
     *
     * @throws ReferenceViolation valor fora da lista do campo
     */
    private function _verifyBrowserChoices(?string $only = null): void
    {
        $errors = $this->_browserChoiceErrors($only);
        if ($errors !== []) {
            throw new ReferenceViolation($errors, array_keys($errors));
        }
    }

    /**
     * As escolhas anotadas que estão fora da lista do campo: campo => mensagem.
     * A que passa sai da anotação; a recusada fica, e a próxima leitura a
     * confere de novo.
     *
     * @return array<string,string>
     */
    private function _browserChoiceErrors(?string $only = null): array
    {
        $pending = $this->_known[self::DECLARED]['qp'] ?? null;
        if (!is_array($pending) || $pending === [] || ($only !== null && !isset($pending[$only]))) {
            return [];
        }
        if ($only !== null) {
            $pending = [$only => $pending[$only]];
        }

        $errors = [];
        foreach ($pending as $name => $print) {
            $name   = (string) $name;
            $source = $this->_known[self::DECLARED]['q'][$name] ?? null;
            $value  = $this->fields[$name] ?? null;
            // A tela deixou de desenhar o campo com fonte, o código pôs outro
            // valor, ou o valor de agora não é mais o que o navegador mandou.
            if (!is_array($source) || empty($source['one']) || isset($this->_assignedNow[$name])
                || !is_scalar($value) || is_bool($value) || self::_fingerprint((string) $value) !== $print) {
                $this->_dropBrowserChoice($name);
                continue;
            }
            if ($this->_outsideSingle($name, $source, (string) $value)) {
                ReferenceGuard::logRefused(sprintf('o campo "%s"', $name));
                $errors[$name] = self::_optionInvalid();
                continue;
            }
            $this->_dropBrowserChoice($name);
            $this->_verifiedNow[$name] = (string) $value;
            // Passou: a mensagem que uma leitura recusada deixou no campo sai da tela.
            $this->_passedNow[$name] = true;
        }

        return $errors;
    }

    // ── Caminho de arquivo: só o que o campo tem (fw#533) ────────────────────
    //
    // O valor de um campo de arquivo é o CAMINHO do arquivo no disco, e o
    // navegador o devolvia: trocado na requisição (o PDF de outra empresa, de
    // nome previsível), era gravado no registro — `form->save()` ou a tela que
    // grava o que leu do `getData()` — e a tela de detalhe assinava a URL de
    // download dele.
    //
    // O valor que o formulário aceita do navegador num campo de arquivo é só o
    // que o campo já TEM: o caminho que veio do registro, o que esta tela
    // gravou, o que o código pôs no campo — ou vazio (remoção). O arquivo
    // enviado nesta requisição não passa por aqui: vai em `$_FILES`, e o
    // caminho dele é o framework quem gera. Qualquer outro caminho é
    // descartado na ENTRADA — e então nenhuma leitura do formulário o vê:
    // `getData()`, `getDataRaw()`, `get()`, `validate()`, `fillRecord()`/
    // `save()`. O mesmo vale para as colunas de arquivo das linhas de uma
    // Lista de itens / Detail Form (takeRowsFromBrowser, beginDetailScope).
    //
    // O que o próprio campo manda continua passando: no campo de imagem
    // (imagem, avatar, assinatura), a imagem nova em data URI — o conteúdo, não
    // um caminho, conferido à parte pelos Tipos aceitos e Tamanho máximo —; a
    // URL de download do arquivo que ele mostra e, na célula da lista, o NOME
    // do arquivo recém-escolhido. No campo de arquivo e no Upload Múltiplo um
    // `data:…` não é nada que o campo mande: ia cru para a coluna.

    /**
     * Um campo foi desenhado com estas props: sendo de arquivo, o caminho que
     * vem do navegador passa a ser conferido (`$_known[DECLARED]['fv']`).
     *
     * @param array<string,mixed> $props as props registradas do campo
     */
    private function _declareFileValue(string $name, array $props): void
    {
        // Campo do editor de um detalhe: é coluna da LINHA (declareDetailFiles).
        if ($this->_editorScope !== null) {
            return;
        }
        $kind = match ((string) ($props['type'] ?? '')) {
            'file'       => 'f',
            'image'      => 'i',
            'multi-file' => 'm',
            default      => null,
        };
        if ($kind === null) {
            // A tela passou a desenhar o campo com outra tag.
            if (isset($this->_known[self::DECLARED]['fv'][$name])) {
                unset($this->_known[self::DECLARED]['fv'][$name]);
                if ($this->_known[self::DECLARED]['fv'] === []) {
                    unset($this->_known[self::DECLARED]['fv']);
                }
            }

            return;
        }
        $this->_openDeclared();
        $this->_known[self::DECLARED]['fv'][$name] = $kind;
    }

    /**
     * Por que o valor `$value`, vindo do navegador para `$field`, não é aceito —
     * ou null quando é (ou quando `$field` não é campo de arquivo).
     */
    private function _fileValueRefusal(string $field, mixed $value): ?string
    {
        $kind = $this->_known[self::DECLARED]['fv'][$field] ?? null;
        if (!is_string($kind) || $value === null || $value === '') {
            return null;   // vazio: remoção
        }
        if (!is_string($value) && !is_int($value)) {
            return 'o campo de arquivo recebeu um valor que não é texto; ficou o arquivo que ele já tinha';
        }
        $value = (string) $value;
        if (trim($value) === '') {
            return null;
        }

        $held = $this->_fileValuesHeld($field);
        if (isset($held[$value])) {
            return null;
        }
        // A imagem nova é o conteúdo, não um caminho — mas só imagem de verdade
        // (fw#538): `data:text/html`, `data:` vazio ou base64 quebrado não entram.
        // Imagem de verdade entra; o tipo e o tamanho que a tela declara são
        // conferidos no Salvar, como sempre. O que não é imagem fica de fora e
        // o Salvar diz por quê, com o motivo da tela quando ela tem um.
        if ($kind === 'i' && MadUploadRules::isDataUrl($value)) {
            $problem = MadUploadRules::inlineImageDataProblem($value);
            if ($problem === null) {
                return null;
            }
            $limits = $this->_known[self::DECLARED]['i'][$field] ?? null;
            $problem = (is_array($limits) ? MadUploadRules::inlineImageProblem($value, $limits) : null) ?? $problem;
            $this->_imageRefused[$field] = $problem;

            return $problem . ' Ficou a imagem que o campo já tinha.';
        }
        if (MadUploadRules::isDataUrl($value)) {
            return 'o campo de arquivo recebeu um conteúdo (data:) no lugar do caminho do arquivo; ficou o arquivo que ele já tinha';
        }
        // URL de download (ou endereço público) do arquivo que o campo mostra:
        // é o que o campo de imagem devolve a cada ação.
        $linked = self::_linkedUpload($value, $held);
        if ($linked !== null && isset($held[$linked])) {
            return null;
        }
        // Upload Múltiplo: a lista por vírgula dos arquivos que ele tem.
        if ($kind === 'm') {
            $paths = array_filter(array_map('trim', explode(',', $value)), static fn (string $p): bool => $p !== '');
            if ($paths !== [] && array_diff($paths, array_map('strval', array_keys($held))) === []) {
                return null;
            }
        }

        return 'o campo de arquivo recebeu um caminho que não é o do arquivo que ele tem (nem o de um envio desta requisição);'
            . ' ficou o arquivo que ele já tinha';
    }

    /**
     * Os caminhos que o campo de arquivo `$field` tem: o valor do formulário
     * (o do registro ao abrir, ou o que o código pôs) e o que a tela entregou
     * ou gravou nele (`$_known[$field]`, ver fileShown / _baseUpdate).
     *
     * @return array<string,true>
     */
    private function _fileValuesHeld(string $field): array
    {
        $held    = [];
        $current = $this->fields[$field] ?? null;
        if (is_scalar($current) && !is_bool($current) && (string) $current !== '') {
            $held[(string) $current] = true;
            foreach (explode(',', (string) $current) as $path) {
                if (trim($path) !== '') {
                    $held[trim($path)] = true;
                }
            }
        }
        $known = $this->_known[$field] ?? null;
        if (is_array($known)) {
            if (is_string($known['v'] ?? null) && $known['v'] !== '') {
                $held[$known['v']] = true;
            }
            foreach (array_keys(is_array($known['k'] ?? null) ? $known['k'] : []) as $path) {
                if ((string) $path !== '') {
                    $held[(string) $path] = true;
                }
            }
        }

        return $held;
    }

    /**
     * O caminho para o qual `$url` aponta, quando é a URL de download do
     * framework (`/app/_mad-download?file=…`) ou o endereço público de um dos
     * caminhos de `$held` — null quando não é.
     *
     * @param array<string,true> $held
     */
    private static function _linkedUpload(string $url, array $held): ?string
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return null;
        }
        if (str_ends_with((string) ($parts['path'] ?? ''), '/_mad-download')) {
            parse_str((string) ($parts['query'] ?? ''), $query);

            return is_string($query['file'] ?? null) ? $query['file'] : null;
        }
        foreach (array_keys($held) as $path) {
            $path = (string) $path;
            if (str_starts_with($path, \Mad\Service\MadPublicUpload::PREFIX . '/')
                && in_array($url, [\Mad\Service\MadPublicUpload::url($path, false), \Mad\Service\MadPublicUpload::url($path, true)], true)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Parece caminho (ou endereço) de arquivo? O nome de um arquivo escolhido
     * no navegador não tem barra nem `:` — o caminho que o framework grava tem
     * sempre a pasta.
     */
    private static function _pathLike(string $value): bool
    {
        return strpbrk($value, "/\\:\0") !== false || str_starts_with($value, '.');
    }

    /**
     * Impressão de cada caminho que as colunas de arquivo `$columns` das
     * linhas `$rows` trazem (a célula de vários arquivos traz uma lista por
     * vírgula). O nome do arquivo escolhido não entra; um `data:…` que a
     * coluna já guardava entra inteiro.
     *
     * @param  list<array<string,mixed>>|array<int|string,mixed> $rows
     * @param  array<string,string>                              $columns coluna => tipo
     * @return array<string,int>
     */
    private static function _cellPathPrints(array $rows, array $columns): array
    {
        $prints = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            foreach (array_keys($columns) as $column) {
                $value = $row[$column] ?? null;
                if (!is_string($value) || $value === '') {
                    continue;
                }
                if (MadUploadRules::isDataUrl($value)) {
                    $prints[substr(sha1($value), 0, 16)] = 1;
                    continue;
                }
                foreach (explode(',', $value) as $path) {
                    $path = trim($path);
                    if ($path !== '' && self::_pathLike($path)) {
                        $prints[substr(sha1($path), 0, 16)] = 1;
                    }
                }
            }
        }

        return $prints;
    }

    /**
     * O valor que o navegador mandou na coluna de arquivo `$column` de uma
     * linha de `$detail`: aceito quando cada caminho dele foi entregue pela
     * tela nessa lista (`fd`) ou gravado por ela nessa linha (`$rowKey`). A
     * célula de arquivo não manda conteúdo (`data:…`): só o que a tela entregou
     * assim passa.
     */
    private function _cellValueTaken(string $detail, string $column, mixed $value, mixed $rowKey): bool
    {
        if ($value === null || $value === '' || $value === []) {
            return true;
        }
        if (!is_string($value) && !is_int($value)) {
            return false;
        }
        $value     = (string) $value;
        $delivered = (array) ($this->_known[self::DECLARED]['d'][$detail]['fd'] ?? []);
        if (MadUploadRules::isDataUrl($value)) {
            return isset($delivered[substr(sha1($value), 0, 16)]);
        }
        $saved     = [];
        if ($rowKey !== null && $rowKey !== '') {
            $cell  = $this->_known[self::_cellKnownName($detail, $column, $rowKey)] ?? null;
            $saved = is_array($cell) && is_array($cell['k'] ?? null) ? $cell['k'] : [];
        }
        foreach (explode(',', $value) as $path) {
            $path = trim($path);
            if ($path === '' || !self::_pathLike($path)) {
                continue;   // o nome do arquivo que o usuário escolheu
            }
            if (!isset($delivered[substr(sha1($path), 0, 16)]) && !array_key_exists($path, $saved)) {
                return false;
            }
        }

        return true;
    }

    /**
     * As linhas de `$detail` sem caminho de arquivo que a tela não entregou: a
     * coluna de arquivo com um caminho trocado chega vazia (ver
     * _cellValueTaken). Nome do campo da recusa no log: `[detalhe]`.
     *
     * @param  array<int|string,mixed> $rows
     * @return array<int|string,mixed>
     */
    private function _withoutForeignCellPaths(string $detail, array $rows, string $pk): array
    {
        $columns = (array) ($this->_known[self::DECLARED]['d'][$detail]['fc'] ?? []);
        if ($columns === []) {
            return $rows;
        }
        $refused = [];
        foreach ($rows as $i => $row) {
            if (!is_array($row)) {
                continue;
            }
            $rowKey = $row[$pk] ?? null;
            if (($rowKey === null || $rowKey === '') && is_scalar($row['__id'] ?? null)) {
                $rowKey = $this->knownRowKey($detail, (string) $row['__id']);
            }
            foreach (array_keys($columns) as $column) {
                if (array_key_exists($column, $row) && !$this->_cellValueTaken($detail, (string) $column, $row[$column], $rowKey)) {
                    $rows[$i][$column] = '';
                    $refused[$column]  = true;
                }
            }
        }
        if ($refused) {
            ksort($refused);
            $this->_refused['[' . $detail . ']'] = 'alguma linha chegou com um caminho de arquivo que a tela não entregou ('
                . implode(', ', array_keys($refused)) . '); a coluna foi esvaziada nessas linhas';
        }

        return $rows;
    }

    // ── Editor HTML: o que chega do navegador é limpo ────────────────────────
    //
    // O conteúdo de um Editor HTML é exibido como HTML (na listagem, no próprio
    // editor, num documento). O que entra por ele passa pela limpeza do
    // MadHtmlSanitizer — fica a formatação, saem `<script>`, atributos de
    // evento e URL `javascript:`.
    //
    // A limpeza rodava só no fillRecord() e só quando a requisição trazia o
    // token `__mad_form` (é ele que diz o tipo de cada campo) — e o token é o
    // navegador quem devolve: sem ele o conteúdo era gravado como veio. E não
    // rodava nunca no que não passa pelo fillRecord(): o Avançar de um wizard
    // que grava a cada etapa, a tela que lê `getData()` e atribui à mão, a
    // coluna de uma linha filha.
    //
    // Agora a tela anota no ESTADO CIFRADO quais campos (e quais colunas de
    // cada detalhe) são Editor HTML, e o valor é limpo na ENTRADA: no que o
    // navegador manda para o campo, nas linhas das listas e no editor de um
    // detalhe. Tudo o que o código da tela lê depois — `get()`, `getData()`,
    // `$form->fields`, as linhas — já vem limpo, e o que é gravado também.

    /**
     * O valor que o navegador mandou para `$field`, limpo quando o campo é um
     * Editor HTML desta tela. Os outros campos passam como vieram.
     *
     * @internal chamado por MadComponent::_applyModelValues()
     */
    public function cleanFromBrowser(string $field, mixed $value): mixed
    {
        // Campo de arquivo com caminho que ele não tem (fw#533) — o campo
        // homônimo de uma propriedade da tela chega por aqui: fica o que o
        // formulário já tinha.
        $refusal = $this->_fileValueRefusal($field, $value);
        if ($refusal !== null) {
            $this->_refused[$field] = $refusal;

            return $this->fields[$field] ?? null;
        }
        if (!is_string($value) || $value === '' || !isset($this->_known[self::DECLARED]['z'][$field])) {
            return $value;
        }

        return \Mad\Util\MadHtmlSanitizer::sanitize($value);
    }

    /**
     * Linha de `$detail` com as colunas de Editor HTML limpas.
     *
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function _cleanRowHtml(string $detail, array $row): array
    {
        foreach ((array) ($this->_known[self::DECLARED]['d'][$detail]['z'] ?? []) as $column => $_) {
            if (isset($row[$column]) && is_string($row[$column]) && $row[$column] !== '') {
                $row[$column] = \Mad\Util\MadHtmlSanitizer::sanitize($row[$column]);
            }
        }

        return $row;
    }

    /**
     * Onde a tela desenha um campo `$field` que NÃO é deste formulário — o
     * editor ou a grade de um detalhe (devolve o nome dele entre aspas), uma
     * tela embutida — ou null.
     *
     * @internal usado nos avisos do log
     */
    public function drawnElsewhere(string $field): ?string
    {
        foreach ((array) ($this->_known[self::DECLARED]['d'] ?? []) as $detail => $entry) {
            if (isset($entry['c'][$field])) {
                return '"' . $detail . '"';
            }
        }

        return isset($this->_known[self::DECLARED]['x'][$field]) ? 'uma tela embutida nesta' : null;
    }

    /**
     * O navegador mandou as linhas de `$name` (`mad_field_lists` /
     * `mad_detail_forms`). Elas entram no formulário — mas de cada linha só as
     * colunas que a lista TEM. O que vem nas colunas fora da grade só é aceito
     * quando é exatamente o que o servidor entregou para aquela linha (a carga
     * do banco, o gancho de carga, `setRows()`, o `df_add` de um before-add):
     * a linha vai inteira para o navegador e volta inteira, e é assim que o
     * valor que o CÓDIGO pôs numa coluna sem campo chega ao Salvar. Coluna fora
     * da grade que volta diferente foi mexida no navegador, e é descartada.
     *
     * @internal chamado por MadComponent::_setFieldListData()
     */
    public function takeRowsFromBrowser(string $name, mixed $rows): void
    {
        // Este canal é de LINHAS: um escalar aqui sempre foi requisição
        // adulterada (caía em `$fields` como se fosse valor de campo).
        if ($name === '' || !is_array($rows)) {
            $this->_refused['[' . $name . ']'] = 'o canal das linhas recebeu um valor que não é lista';

            return;
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                $this->_refused['[' . $name . ']'] = 'o canal das linhas recebeu um valor que não é linha';

                return;
            }
        }

        if ($rows === []) {
            $this->_rowsEmptied[$name] = true;
        }

        // Coluna com "Visível para" que nega quem salva (fórum #545): o que o
        // navegador mandar nela não entra — o item já gravado fica com o valor
        // do banco e o novo, com o padrão do banco.
        $rows = self::withoutDetailKeys($rows, $this->deniedDetailKeys($name));

        if (!$this->declares()) {
            $this->fields[$name] = $this->_rowsFromBrowser[$name] = $rows;

            return;
        }

        $entry = $this->_known[self::DECLARED]['d'][$name] ?? null;
        if (!is_array($entry)) {
            // Lista escrita à mão que o servidor desenhou, ou liberada com accept().
            if (isset($this->_known[self::DECLARED]['l'][$name]) || isset($this->_known[self::DECLARED]['k'][$name])) {
                $this->fields[$name] = $this->_rowsFromBrowser[$name] = $rows;

                return;
            }
            $this->_refused['[' . $name . ']'] = 'a tela não tem uma lista com este nome';

            return;
        }

        $shown = (array) ($entry['c'] ?? []);
        $pk    = is_string($entry['pk'] ?? null) ? $entry['pk'] : 'id';
        $sent  = (array) ($entry['s'] ?? []);

        $dropped = [];
        foreach ($rows as $i => $row) {
            $print = self::_offGridPrint($row, $shown, $pk);
            if ($print === null || isset($sent[$print])) {
                continue;
            }
            foreach ($row as $column => $value) {
                $column = (string) $column;
                if (self::_isRowColumn($column, $shown, $pk)) {
                    continue;
                }
                unset($rows[$i][$column]);
                if ($value !== null && $value !== '' && $value !== []) {
                    $dropped[$column] = true;
                }
            }
        }
        if ($dropped) {
            ksort($dropped);
            $this->_refused['[' . $name . ']'] = 'alguma linha chegou com valor que o servidor não entregou nas colunas que a lista não tem ('
                . implode(', ', array_keys($dropped)) . '); nessas linhas só as colunas da lista foram aceitas';
        }

        // Coluna de arquivo: só o caminho que a tela entregou (fw#533).
        $rows = $this->_withoutForeignCellPaths($name, $rows, $pk);

        // Coluna que o editor do detalhe desenha com Editor HTML: limpa.
        if (!empty($entry['z'])) {
            foreach ($rows as $i => $row) {
                $rows[$i] = $this->_cleanRowHtml($name, $row);
            }
        }

        $this->fields[$name] = $this->_rowsFromBrowser[$name] = $rows;
    }

    /**
     * `$column` de uma linha é da lista? — coluna declarada (a de exibição com
     * caminho de relacionamento também é declarada), a chave da linha (diz
     * QUAL é a linha; o Salvar a procura sempre sob o pai) ou metadado `__*`
     * (nunca é gravado).
     */
    private static function _isRowColumn(string $column, array $shown, string $pk): bool
    {
        return $column === $pk
            || isset($shown[$column])
            || str_starts_with($column, '__');
    }

    /**
     * Impressão digital das colunas de uma linha que a lista NÃO tem, presa à
     * chave da linha — null quando a linha não traz nenhuma. É calculada sobre
     * a linha como ela vai para o navegador e como volta dele (vazio e nulo são
     * a mesma coisa; 10.0 e 10 também, pelo JSON).
     *
     * @param array<string,mixed> $row
     * @param array<string,mixed> $shown colunas que a lista tem
     */
    private static function _offGridPrint(array $row, array $shown, string $pk): ?string
    {
        $plain = static function (mixed $value) use (&$plain): mixed {
            if (is_array($value)) {
                return array_map($plain, $value);
            }

            return $value === '' ? null : $value;
        };

        $rest = [];
        foreach ($row as $column => $value) {
            $column = (string) $column;
            if (!self::_isRowColumn($column, $shown, $pk)) {
                $rest[$column] = $plain($value);
            }
        }
        if ($rest === []) {
            return null;
        }
        ksort($rest);

        $key = $row[$pk] ?? null;

        return self::_fingerprint(['r' => $rest, 'k' => (is_scalar($key) && $key !== '') ? (string) $key : null]);
    }

    /**
     * Impressões das colunas fora da grade de `$rows`, como o servidor as
     * entrega para `$name`.
     *
     * @return array<string,int>
     */
    private function _rowPrints(string $name, array $rows): array
    {
        $entry = $this->_known[self::DECLARED]['d'][$name] ?? null;
        if (!is_array($entry)) {
            return [];
        }
        $shown = (array) ($entry['c'] ?? []);
        $pk    = is_string($entry['pk'] ?? null) ? $entry['pk'] : 'id';

        $prints = [];
        foreach ($rows as $row) {
            if (is_object($row)) {
                $row = method_exists($row, 'toArray') ? $row->toArray() : (array) $row;
            }
            if (!is_array($row)) {
                continue;
            }
            $print = self::_offGridPrint($row, $shown, $pk);
            if ($print !== null) {
                $prints[$print] = 1;
            }
        }

        return $prints;
    }

    /**
     * O render em curso desenha `$name` com estas linhas (as que vão no HTML).
     * Só vira "o que o servidor entregou" se o HTML for mesmo para o navegador
     * (renderDelivered).
     *
     * @internal chamado pelas views do framework (field-list / detail-form), depois de declararem as colunas
     */
    public function rowsRendered(string $name, array $rows): void
    {
        if ($name === '' || !$this->declares() || !isset($this->_known[self::DECLARED]['d'][$name])) {
            return;
        }
        $this->_renderingRows[$name] = $this->_rowPrints($name, $rows);
        $this->_renderingFileCells[$name] = self::_cellPathPrints($rows, (array) ($this->_known[self::DECLARED]['d'][$name]['fc'] ?? []));
    }

    /**
     * A resposta de uma ação leva linhas para `$name` (`setRows()` troca todas;
     * o `df_add` de um before-add acrescenta ou troca uma): passam a ser o que
     * o servidor entregou.
     *
     * @internal chamado por MadComponent::_noteResponseOps()
     */
    public function rowsSent(string $name, array $rows, bool $replace): void
    {
        $this->_keylessSent($name, $rows, $replace);

        // Lista gravada à mão: as linhas que o `loadDetailRows()` leu nesta
        // ação estão indo para o navegador — a base delas passa a valer.
        if ($replace && $name !== '') {
            $this->_rowsReplaced[$name] = true;
            $this->_applyHandBase($name);
        }

        if ($name === '' || !$this->declares() || !isset($this->_known[self::DECLARED]['d'][$name])) {
            return;
        }
        $prints = $this->_rowPrints($name, $rows);
        if (!$replace) {
            $prints += (array) ($this->_known[self::DECLARED]['d'][$name]['s'] ?? []);
        }
        if ($prints) {
            $this->_known[self::DECLARED]['d'][$name]['s'] = $prints;
        } else {
            unset($this->_known[self::DECLARED]['d'][$name]['s']);
        }
        // Os caminhos de arquivo dessas linhas também foram entregues (fw#533).
        $paths = self::_cellPathPrints($rows, (array) ($this->_known[self::DECLARED]['d'][$name]['fc'] ?? []));
        if (!$replace) {
            $paths += (array) ($this->_known[self::DECLARED]['d'][$name]['fd'] ?? []);
        }
        $this->_setDeliveredCellPaths($name, $paths);
    }

    /** Os caminhos que as colunas de arquivo de `$name` entregaram ao navegador (`fd`). */
    private function _setDeliveredCellPaths(string $name, array $prints): void
    {
        if (!isset($this->_known[self::DECLARED]['d'][$name])) {
            return;
        }
        if ($prints) {
            $this->_known[self::DECLARED]['d'][$name]['fd'] = $prints;
        } else {
            unset($this->_known[self::DECLARED]['d'][$name]['fd']);
        }
    }

    /**
     * O que chegou do navegador nesta requisição e não foi aceito (nome =>
     * motivo; as listas vêm como `[nome]` e a coluna que o formulário não
     * grava a partir da tela como `!nome`). Esvazia ao ser lido.
     *
     * @internal lido por MadComponent para o aviso no log
     *
     * @return array<string,string>
     */
    public function pullRefused(): array
    {
        $refused = $this->_refused;
        $this->_refused = [];

        return $refused;
    }

    /**
     * Roda `$fn` com `$fields` como o formulário PRINCIPAL os tem — sem os
     * campos do editor de detalhe que o escopo aberto pôs por cima.
     */
    private function _withMasterFields(callable $fn): mixed
    {
        $scope  = $this->_detailScope;
        $scoped = $this->fields;

        foreach ($this->_detailScopeInput as $field => $_) {
            if (array_key_exists($field, $this->_detailScopeBackup)) {
                $this->fields[$field] = $this->_detailScopeBackup[$field];
            } else {
                unset($this->fields[$field]);
            }
        }
        $this->_detailScope = null;
        $this->_dataCache   = null;

        try {
            return $fn();
        } finally {
            $this->fields       = $scoped;
            $this->_detailScope = $scope;
            $this->_dataCache   = null;
        }
    }

    /**
     * Colunas que o formulário nunca atribui a um Model a partir da TELA, nem
     * quando alguém as declara como campo (um oculto posto por engano): a
     * chave gerada pelo banco, as colunas de controle (quando/quem criou,
     * alterou, excluiu — pelos nomes que a plataforma administra e pelos que o
     * Model configurou) e a empresa, quando a tabela é isolada por empresa.
     *
     * Continuam sendo gravadas pelo que o CÓDIGO atribui: no próprio registro,
     * nos extras de `save($registro, [...])` ou com `set()` na mesma
     * requisição — e pelo que o Model e o framework carimbam.
     *
     * A unidade (`unit_id`) fica de fora de propósito: com Multi-unidade ela
     * pode ser campo da tela, e quem confere é o Model (só aceita unidade do
     * usuário — BelongsToUnit).
     *
     * @return array<string,string> coluna => o que ela é
     */
    private static function _screenGuarded(\Illuminate\Database\Eloquent\Model $record): array
    {
        $guarded = array_fill_keys(self::CONTROL_COLUMNS, 'coluna de controle');

        foreach (self::CONTROL_GETTERS as $getter) {
            if (!method_exists($record, $getter)) {
                continue;
            }
            try {
                $column = $record->{$getter}();
            } catch (\Throwable $e) {
                $column = null;
            }
            if (is_string($column) && $column !== '') {
                $guarded[$column] = 'coluna de controle';
            }
        }

        if ($record->getIncrementing() && is_string($record->getKeyName()) && $record->getKeyName() !== '') {
            $guarded[$record->getKeyName()] = 'chave do registro';
        }

        try {
            if (method_exists($record, 'madTenantScoped') && $record::madTenantScoped()) {
                $guarded['tenant_id'] = 'empresa do registro';
            }
        } catch (\Throwable $e) {
            // sem config: não há isolamento por empresa a proteger
        }

        return $guarded;
    }

    /** Colunas de controle pelos nomes que a plataforma administra (nunca são campo de formulário gerado). */
    private const CONTROL_COLUMNS = [
        'created_at', 'updated_at', 'deleted_at',
        'created_by', 'updated_by', 'deleted_by',
        'created_by_user_id', 'updated_by_user_id', 'deleted_by_user_id',
        'created_by_unit_id',
    ];

    /** Métodos com que o Model informa as SUAS colunas de controle (Eloquent, HasMadAudit, HasMadSoftDeletes). */
    private const CONTROL_GETTERS = [
        'getCreatedAtColumn', 'getUpdatedAtColumn', 'getDeletedAtColumn',
        'getCreatedByColumn', 'getUpdatedByColumn', 'getDeletedByColumn',
        'getCreatedByUserIdColumn', 'getUpdatedByUserIdColumn', 'getDeletedByUserIdColumn',
        'getCreatedByUnitIdColumn',
    ];

    /**
     * Tira de `$values` (o que vai ser atribuído a `$record`) as colunas que o
     * formulário não grava a partir da tela — menos as que o código atribuiu
     * nesta requisição.
     *
     * @param  array<string,mixed> $values
     * @return array<string,mixed>
     */
    private function _withoutScreenGuarded(\Illuminate\Database\Eloquent\Model $record, array $values, string $detail = ''): array
    {
        $posted = $detail === '' ? ($_POST['mad_model'] ?? null) : null;
        $posted = is_array($posted) ? $posted : [];

        foreach (self::_screenGuarded($record) as $column => $what) {
            if (!array_key_exists($column, $values) || ($detail === '' && isset($this->_assignedNow[$column]))) {
                continue;
            }
            $value = $values[$column];
            unset($values[$column]);
            // Só avisa do valor que o navegador mandou e que mudaria o
            // registro: o campo que só exibe a data de criação manda de volta
            // o que recebeu, e isso não é tentativa de ninguém.
            if (array_key_exists($column, $posted) && !self::_sameAsStored($record, $column, $value)) {
                $this->_refused['!' . $column] = $what;
            }
        }

        return $values;
    }

    /** `$value` é o que `$record` já tem gravado em `$column`? (datas comparadas pelo instante, não pelo formato) */
    private static function _sameAsStored(\Illuminate\Database\Eloquent\Model $record, string $column, mixed $value): bool
    {
        $empty  = static fn (mixed $v): bool => $v === null || $v === '';
        $stored = $record->exists ? $record->getRawOriginal($column) : null;
        if ($empty($stored) || $empty($value)) {
            return $empty($stored) && $empty($value);
        }
        if (!is_scalar($stored) || !is_scalar($value)) {
            return false;
        }
        if ((string) $stored === (string) $value) {
            return true;
        }
        $a = strtotime((string) $stored);
        $b = strtotime((string) $value);

        return $a !== false && $b !== false && abs($a - $b) < 60;
    }

    // ── Campo da tela que NÃO é coluna do registro ────────────────────────────
    //
    // O `fill()` do Eloquent honra o `$fillable` e descarta, calado, a chave
    // que o Model não aceita. Para o campo que não é coluna da tabela — a
    // coluna foi renomeada e a tela ficou com o nome antigo, o nome foi
    // digitado errado no Blade — isso era: o usuário digita, salva, vê
    // "Registro salvo com sucesso!" e o valor não está em lugar nenhum.
    //
    // Mas nem todo campo sem coluna é engano: a confirmação da senha, o
    // interruptor que só mostra uma seção, o campo que o código lê e grava em
    // outra tabela são campos SÓ DE TELA, e existem em toda aplicação. O
    // formulário separa os dois pelo que a TELA diz:
    //
    //  - ERRO (o Salvar é recusado, com a mensagem no campo): o campo que a
    //    plataforma GEROU para uma coluna desta tabela (a tag traz a âncora do
    //    gerador, `data-mad-entity-id`) e cujo nome não é coluna dela. Não há
    //    para onde o valor ir;
    //  - AVISO (o Salvar segue, e a resposta diz o que ficou de fora): o campo
    //    sem a âncora em que o usuário digitou AGORA, que não é coluna e que a
    //    tela não usa — ver _screenUses(). Vale também para a coluna de uma
    //    Lista de itens / Detail Form que não é coluna da tabela da linha;
    //  - NADA: o campo só de tela. A tela o declara com `screen-only` na tag
    //    ou `$this->form->screenOnly('campo')` — ou simplesmente o USA: lê com
    //    `get()` ou o formulário inteiro com `getData()`/`getDataRaw()`,
    //    valida, cita o nome no código PHP dela, usa numa condição `*-when`. Também o campo `secao__coluna` do assistente (quem grava a
    //    seção é a tela), o somente leitura, o desabilitado, o que o código
    //    atribuiu e o que o Model conhece (mutator, relação, cast).
    //
    // O que a conferência precisa viaja no estado cifrado, em DECLARED: `a` =
    // campos com a âncora (nome => tabela no modelo de dados), `o` = os só de
    // tela, `v` = a impressão digital do valor padrão que a tag desenhou (o
    // navegador o devolve sem ninguém ter digitado), `t` (por detalhe) = as
    // colunas em que o usuário digita, e `n`, que marca a tela desenhada por
    // esta versão — a que foi aberta antes salva como sempre salvou.

    /** A tela foi desenhada por uma versão que anota o que o Salvar não grava? */
    private function _notesNotStored(): bool
    {
        return !$this->_openedBefore && !empty($this->_known[self::DECLARED]['n']);
    }

    /**
     * Declara campos SÓ DE TELA: o valor deles não é do registro — a tela o usa
     * (uma confirmação, um interruptor que só mostra uma seção, um campo que o
     * JavaScript lê) e o Salvar não o grava nem avisa.
     *
     * Chame no `mount()` (ou no `onEdit()`): fica guardado no estado da tela.
     *
     *   public function mount(array $params = []): void
     *   {
     *       $this->form = new MadForm('form');
     *       $this->form->screenOnly('confirmar_email', 'mostrar_entrega');
     *   }
     *
     * Na tag é o atributo `screen-only`:
     *
     *   <mad-switch-field name="mostrar_entrega" label="Entrega em outro endereço" screen-only />
     *
     * Vale também para a coluna de uma Lista de itens / Detail Form, pelo nome
     * da coluna. Não é preciso para o campo que o código da tela já lê
     * (`$this->form->get('campo')`, `$data->campo`), valida ou usa numa
     * condição `visible-when`: esses o formulário reconhece sozinho.
     */
    public function screenOnly(string ...$fields): static
    {
        if ($this->_openedBefore) {
            return $this;
        }
        $this->_openDeclared();
        foreach ($fields as $field) {
            if ($field !== '') {
                $this->_known[self::DECLARED]['o'][$field] = 1;
            }
        }

        return $this;
    }

    /**
     * O campo foi desenhado com `readonly` ou `disabled` na tag: o usuário não
     * digita nele (fórum #461). O valor que volta do navegador é o que a tela
     * pôs lá (`fill` de um combo, `compute`), e o Salvar não avisa "Valor não
     * gravado" dele, como já não avisava do campo travado por
     * `$this->form->readonly()`/`disable()`. Só tira o aviso: o que grava ou
     * deixa de gravar não muda.
     *
     * @internal chamado pelo Blade compilado (MadFormRegistry::lockedByTag)
     */
    public function lockedByTag(string $name): void
    {
        if ($name === '' || $this->_openedBefore || $this->_editorScope !== null) {
            return;
        }
        $this->_openDeclared();
        $this->_known[self::DECLARED]['l'][$name] = 1;
    }

    /** O usuário não digita no campo: travado pelo código ou pela tag. */
    private function _lockedForUser(string $name): bool
    {
        return !empty($this->readonly[$name]) || !empty($this->disabled[$name])
            || isset($this->_known[self::DECLARED]['l'][$name]) || $this->isReadonlyFor($name);
    }

    /**
     * A tag do campo traz a âncora do gerador: a plataforma o criou para uma
     * coluna da tabela `$entity` (o número dela no modelo de dados).
     *
     * @internal chamado pelo Blade compilado (MadFormRegistry::anchored)
     */
    public function declareColumnField(string $name, int $entity): void
    {
        // Dentro de <mad-detail-fields> o campo é coluna da LINHA.
        if ($name === '' || $entity <= 0 || $this->_openedBefore || $this->_editorScope !== null) {
            return;
        }
        $this->_openDeclared();
        $this->_known[self::DECLARED]['a'][$name] = $entity;
    }

    /**
     * O campo foi desenhado com o valor padrão da tag (`value="..."`), não com
     * um valor do registro: o navegador vai devolvê-lo sem ninguém ter digitado.
     *
     * @internal chamado por MadFieldValue::resolve()
     */
    public function noteFieldDefault(string $name, string $value): void
    {
        if ($name === '' || $value === '' || $this->_openedBefore || $this->_editorScope !== null) {
            return;
        }
        $this->_openDeclared();
        $this->_known[self::DECLARED]['v'][$name] = self::_fingerprint($value);
    }

    /**
     * Oferece valores aos campos VAZIOS do próximo desenho da tela — o "Novo"
     * de uma listagem aberta dentro da linha ou num transporter já vem com o
     * registro pai escolhido (`cliente_id`).
     *
     * O valor aparece no campo pelo contexto de render (fieldsForRender) e só
     * vira valor do formulário quando a tela desenha um campo com aquele nome
     * (declareField → _takeOffered): parâmetro que não é campo não chega ao
     * Salvar. Campo que já tem valor fica com o dele. Não entra no estado;
     * `offerValues([])` retira a oferta.
     *
     * @internal chamado por MadComponent::_offerForwardParams()
     *
     * @param array<string,mixed> $values
     */
    public function offerValues(array $values): void
    {
        $this->_offered = [];
        foreach ($values as $name => $value) {
            if (!is_string($name) || $name === '' || !is_scalar($value) || is_bool($value) || (string) $value === '') {
                continue;
            }
            if (!self::_isBlank($this->fields[$name] ?? null)) {
                continue;
            }
            $this->_offered[$name] = (string) $value;
        }
    }

    /**
     * Os campos como o desenho os lê (MadComponent::_publicPropsForContext):
     * os do formulário, com os valores oferecidos nos que estão vazios.
     *
     * @return array<string,mixed>
     */
    public function fieldsForRender(): array
    {
        $fields = $this->fields;
        foreach ($this->_offered as $name => $value) {
            if (self::_isBlank($fields[$name] ?? null)) {
                $fields[$name] = $value;
            }
        }

        return $fields;
    }

    /** O campo `$name` foi desenhado: o valor oferecido a ele vira valor do formulário. */
    private function _takeOffered(string $name): void
    {
        if (!isset($this->_offered[$name])) {
            return;
        }
        $value = $this->_offered[$name];
        unset($this->_offered[$name]);
        if (!self::_isBlank($this->fields[$name] ?? null)) {
            return;
        }
        $this->fields[$name] = $value;
        $this->_dataCache    = null;
        // Volta do navegador sem ninguém ter digitado, como o valor padrão.
        $this->noteFieldDefault($name, $value);
    }

    private static function _isBlank(mixed $value): bool
    {
        return $value === null || $value === '';
    }

    /**
     * Colunas de uma Lista de itens em que o usuário DIGITA (fora as só de
     * leitura, desabilitadas, calculadas e ocultas).
     *
     * @internal chamado pela view do framework (field-list), depois de registrar a lista
     *
     * @param array<string,string> $columns coluna => rótulo (é o rótulo que vai no aviso)
     * @param string               $label   título da lista, quando ela tem
     */
    public function detailTypedColumns(string $name, array $columns, string $label = ''): void
    {
        if ($name === '' || !isset($this->_known[self::DECLARED]['d'][$name])) {
            return;
        }
        $typed = [];
        foreach ($columns as $column => $text) {
            $text = trim(strip_tags((string) $text));
            $typed[(string) $column] = $text !== '' ? $text : 1;
        }
        $this->_known[self::DECLARED]['d'][$name]['t'] = $typed;

        $label = trim(strip_tags($label));
        if ($label !== '') {
            $this->_known[self::DECLARED]['d'][$name]['tl'] = $label;
        } else {
            unset($this->_known[self::DECLARED]['d'][$name]['tl']);
        }
    }

    /**
     * Colunas da tabela de `$record`, em minúsculas (nome => true) — null
     * quando não dá para ler (driver, permissão): aí nada é conferido.
     *
     * @return array<string,true>|null
     */
    private function _tableColumns(\Illuminate\Database\Eloquent\Model $record): ?array
    {
        try {
            $connection = $record->getConnection();
            $key = $connection->getName() . '|' . $record->getTable();
        } catch (\Throwable) {
            return null;
        }

        if (!array_key_exists($key, $this->_tableColumnsCache)) {
            $columns = null;
            try {
                $names = $connection->getSchemaBuilder()->getColumnListing($record->getTable());
                if ($names) {
                    $columns = array_fill_keys(array_map(static fn ($n) => strtolower((string) $n), $names), true);
                }
            } catch (\Throwable) {
                // sem schema: não há como dizer o que é coluna
            }
            $this->_tableColumnsCache[$key] = $columns;
        }

        return $this->_tableColumnsCache[$key];
    }

    /** O Model trata `$name` por conta própria (mutator, atributo calculado, relação, cast)? */
    private static function _modelKnows(\Illuminate\Database\Eloquent\Model $record, string $name): bool
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            return false;
        }
        $studly = str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $name)));
        $camel  = lcfirst($studly);

        try {
            return method_exists($record, 'set' . $studly . 'Attribute')
                || method_exists($record, 'get' . $studly . 'Attribute')
                || method_exists($record, $camel)
                || method_exists($record, $name)
                || property_exists($record, $name)
                || array_key_exists($name, $record->getCasts());
        } catch (\Throwable) {
            return true;   // na dúvida, o campo é do Model
        }
    }

    /**
     * `$value` é algo que o usuário pôs no campo? — não o vazio, nem o
     * "desligado" de um interruptor, nem o valor padrão que a tag desenhou.
     *
     * @param array<string,mixed> $props props do campo no schema do formulário
     */
    private function _typedValue(string $name, mixed $value, array $props): bool
    {
        if (!is_scalar($value) || is_bool($value)) {
            return false;
        }
        $text = trim((string) $value);
        if ($text === '') {
            return false;
        }
        if (in_array((string) ($props['type'] ?? ''), ['switch', 'checkbox'], true)) {
            $off = array_map('strval', array_filter(
                [$props['value_off'] ?? null, '0', 'false', 'off', 'N'],
                static fn ($v) => $v !== null && $v !== '',
            ));
            if (in_array($text, $off, true)) {
                return false;
            }
        }

        return ($this->_known[self::DECLARED]['v'][$name] ?? null) !== self::_fingerprint((string) $value);
    }

    /**
     * A tela USA o campo `$name`? — o código dela o leu (`get()`), validou, ou
     * cita o nome: `->nome`, `'nome'`, `"nome"` no PHP da tela e das classes
     * do app de que ela herda (o nome escrito só num `name="..."` de um Blade
     * embutido no PHP não conta: é a própria tag).
     *
     * Devolve null quando não dá para saber (fora de uma requisição de tela,
     * fonte ilegível): quem chama trata como "usa" — na dúvida, nada de aviso.
     */
    private function _screenUses(string $name): ?bool
    {
        if (isset($this->_usedNow[$name]) || isset($this->_assignedNow[$name])) {
            return true;
        }

        $screen = MadFormRegistry::actingScreen();
        if (!is_object($screen) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            return null;
        }

        $sources = self::_screenSources($screen);
        if ($sources === null) {
            return null;
        }

        $quoted  = preg_quote($name, '/');
        $pattern = '/(?:->|[\'"])' . $quoted . '(?![A-Za-z0-9_])/';
        $ownTag  = '/(?<![\w:.-])(?:name|field|mad:model(?:\.live)?|data-mad-model(?:-live)?)\s*=\s*([\'"])' . $quoted . '\1/';
        foreach ($sources as $source) {
            if (!str_contains($source, $name)) {
                continue;
            }
            if (preg_match($pattern, (string) preg_replace($ownTag, '', $source))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Fonte PHP da tela: a classe, as classes do APP de que ela herda e as
     * traits delas (o que é do framework ou de `vendor/` fica de fora). Null
     * quando alguma não pôde ser lida.
     *
     * @return list<string>|null
     */
    private static function _screenSources(object $screen): ?array
    {
        $files = [];
        try {
            $classes = [];
            for ($class = new \ReflectionClass($screen); $class; $class = $class->getParentClass()) {
                $classes[] = $class;
                foreach ($class->getTraits() as $trait) {
                    $classes[] = $trait;
                }
            }
            foreach ($classes as $class) {
                $file = $class->getFileName();
                if ($file === false) {
                    if ($class->isInternal()) {
                        continue;
                    }

                    return null;   // classe sem arquivo (eval): não dá para ler
                }
                $normalized = str_replace('\\', '/', $file);
                if (str_contains($normalized, '/vendor/') || str_contains($normalized, '/mad-framework/')) {
                    continue;
                }
                $files[$file] = true;
            }
        } catch (\Throwable) {
            return null;
        }
        if ($files === []) {
            return null;
        }

        $sources = [];
        foreach (array_keys($files) as $file) {
            if (!array_key_exists($file, self::$_screenSourceCache)) {
                $source = @file_get_contents($file);
                self::$_screenSourceCache[$file] = is_string($source) ? $source : null;
            }
            if (self::$_screenSourceCache[$file] === null) {
                return null;
            }
            $sources[] = self::$_screenSourceCache[$file];
        }

        return $sources;
    }

    /**
     * Antes do `fill()` do registro: os campos da tela com valor que o Model
     * vai descartar porque NÃO são coluna da tabela.
     *
     * Lança MadValidationException para o campo gerado pela plataforma (o
     * `asInline()` de todo `onSave` pinta a mensagem no campo; nada é gravado)
     * e anota para o aviso o campo sem a âncora que a tela não usa.
     *
     * @param array<string,mixed>                $values o que vai para o `fill()` (só escalares)
     * @param array<string,array<string,mixed>>  $schema
     *
     * @throws MadValidationException
     */
    private function _fieldsWithoutColumn(\Illuminate\Database\Eloquent\Model $record, array $values, array $schema): void
    {
        if (!$this->_notesNotStored() || $values === []) {
            return;
        }
        // Model que não aceita atribuição em massa nenhuma: o próprio Eloquent
        // recusa, com exceção — não é descarte calado.
        if ($record->totallyGuarded()) {
            return;
        }

        $declared = (array) ($this->_known[self::DECLARED]['k'] ?? []);
        $marked   = (array) ($this->_known[self::DECLARED]['o'] ?? []);
        $columns  = null;

        $orphans = [];
        foreach ($values as $name => $value) {
            $name = (string) $name;
            // O Model aceita: o valor tem para onde ir. (A tela que grava o
            // mesmo formulário em DOIS registros não é avisada do campo que só
            // o outro tem.)
            if ($record->isFillable($name)) {
                $this->_storedNow[$name] = true;
                unset($this->_notStored['fields'][$name]);
                continue;
            }
            if (!isset($declared[$name]) || isset($marked[$name]) || isset($this->_assignedNow[$name])
                || str_contains($name, '__')) {
                continue;
            }
            if (!$this->_typedValue($name, $value, (array) ($schema[$name] ?? []))) {
                // Sem valor digitado o campo passa — e a mensagem que um Salvar
                // recusado deixou nele sai da tela (só no campo sem coluna: na
                // coluna de verdade a mensagem pode ser de outra regra).
                if (isset($this->_known[self::DECLARED]['a'][$name])) {
                    $columns ??= $this->_tableColumns($record) ?? false;
                    if ($columns !== false && !isset($columns[strtolower($name)])) {
                        $this->_passedNow[$name] = true;
                    }
                }
                continue;
            }
            $columns ??= $this->_tableColumns($record) ?? false;
            if ($columns === false) {
                return;   // sem as colunas da tabela não há o que afirmar
            }
            // Coluna que o Model protege (fora do `$fillable`) é outra história:
            // ela existe, e quem decide o que grava nela é o código.
            if (isset($columns[strtolower($name)]) || self::_modelKnows($record, $name)) {
                continue;
            }
            $orphans[] = $name;
        }
        if ($orphans === []) {
            return;
        }

        // De que tabela do modelo de dados é ESTE registro: a dos campos com
        // âncora que são coluna dele. O campo gerado para outra tabela (a
        // seção de outra entidade, gravada pelo código) não é órfão desta.
        $votes = [];
        foreach ((array) ($this->_known[self::DECLARED]['a'] ?? []) as $field => $entity) {
            if (isset($columns[strtolower((string) $field)])) {
                $votes[(int) $entity] = ($votes[(int) $entity] ?? 0) + 1;
            }
        }
        arsort($votes);
        $entities = array_keys($votes);
        $entity   = ($entities && (count($entities) === 1 || $votes[$entities[0]] > $votes[$entities[1]])) ? $entities[0] : null;

        $labels = $this->_fieldLabels();
        $posted = $_POST['mad_model'] ?? null;
        $posted = is_array($posted) ? $posted : [];
        $table  = (string) $record->getTable();

        $errors = [];
        foreach ($orphans as $name) {
            $label = trim((string) ($labels[$name] ?? '')) ?: $name;

            if ($entity !== null && (int) ($this->_known[self::DECLARED]['a'][$name] ?? 0) === $entity) {
                $errors[$name] = self::_text(
                    'mad.form.field_without_column',
                    ['field' => $label, 'table' => $table, 'name' => $name],
                    'O campo :field não está ligado a nenhuma coluna da tabela :table: o valor digitado não seria gravado. Avise o administrador do sistema (campo `:name`).',
                );
                continue;
            }

            // Sem a âncora: só o que o usuário digitou nesta requisição, num
            // campo em que ele pode digitar e que a tela não usa.
            if (isset($this->_storedNow[$name]) || isset($this->_notStored['fields'][$name])
                || !array_key_exists($name, $posted) || $this->_lockedForUser($name)
                || $this->_screenUses($name) !== false) {
                continue;
            }
            $this->_notStored['fields'][$name] = ['label' => $label, 'table' => $table];
        }

        if ($errors) {
            throw new MadValidationException($errors, array_keys($errors), '', $this->_knownFieldNames($this->fields));
        }
    }

    // ── Coluna que EXISTE e que o registro não aceita da tela ────────────────
    //
    // O `fill()` descarta também a coluna que existe e está fora do
    // `$fillable` (ou em `$guarded`), e o formulário não grava da tela a chave
    // nem as colunas de controle. Mas proteger a coluna no Model e atribuí-la
    // no código é padrão legítimo (`if ($admin) $user->papel = $data->papel;`,
    // a senha que vira hash): no `fillRecord()` não dá para decidir. Ele anota
    // o que o usuário trocou, e o fim da ação confere se a coluna continua com
    // o valor de antes — o código que atribuiu qualquer coisa nela a tira do
    // aviso.

    /**
     * Antes do `fill()` do registro: anota as colunas que existem, que o
     * registro não vai aceitar da tela e cujo valor o usuário trocou num
     * campo em que ele pode digitar.
     *
     * @param array<string,mixed>               $values  o que vai para o `fill()` (só escalares)
     * @param array<string,mixed>               $dropped o que o _withoutScreenGuarded() tirou
     * @param array<string,array<string,mixed>> $schema
     */
    private function _noteGuardedTyped(\Illuminate\Database\Eloquent\Model $record, array $values, array $dropped, array $schema): void
    {
        if (!$this->_notesNotStored() || $record->totallyGuarded()) {
            return;
        }
        $candidates = array_filter($dropped, static fn ($v) => !is_array($v));
        foreach ($values as $name => $value) {
            if (!$record->isFillable((string) $name)) {
                $candidates[$name] = $value;
            }
        }
        if ($candidates === []) {
            return;
        }

        $declared = (array) ($this->_known[self::DECLARED]['k'] ?? []);
        $marked   = (array) ($this->_known[self::DECLARED]['o'] ?? []);
        $posted   = $_POST['mad_model'] ?? null;
        $posted   = is_array($posted) ? $posted : [];
        $columns  = null;
        $labels   = null;

        foreach ($candidates as $name => $value) {
            $name = (string) $name;
            // Só o campo que a tela desenhou, em que o usuário pode digitar, com
            // o valor que veio do navegador nesta requisição.
            if (!isset($declared[$name]) || isset($marked[$name]) || isset($this->_assignedNow[$name])
                || str_contains($name, '__') || !array_key_exists($name, $posted)
                || $this->_lockedForUser($name)) {
                continue;
            }
            $columns ??= $this->_tableColumns($record) ?? false;
            if ($columns === false) {
                return;   // sem as colunas da tabela não há o que afirmar
            }
            if (!isset($columns[strtolower($name)])) {
                continue;   // não é coluna: é o caso do _fieldsWithoutColumn()
            }

            $props   = (array) ($schema[$name] ?? []);
            $before  = $record->exists ? $record->getRawOriginal($name) : null;
            $changed = $record->exists
                ? !(self::_sameListValue($record, $name, $value) ?? self::_sameColumnValue($before, $value, $props))
                : $this->_typedValue($name, $value, $props);
            if (!$changed) {
                unset($this->_guardedTyped[$name]);
                continue;
            }

            $labels ??= $this->_fieldLabels();
            $this->_guardedTyped[$name] = [
                'record'    => $record,
                'before'    => $before,
                'label'     => trim((string) ($labels[$name] ?? '')) ?: $name,
                'table'     => (string) $record->getTable(),
                'committed' => false,
            ];
            // Transação desfeita: o erro do Salvar basta (nada de "o restante foi salvo").
            $this->_afterCommit($record, function () use ($name, $record): void {
                if (($this->_guardedTyped[$name]['record'] ?? null) === $record) {
                    $this->_guardedTyped[$name]['committed'] = true;
                }
            });
        }
    }

    /**
     * No fim da ação: das colunas anotadas por _noteGuardedTyped(), as que o
     * registro gravou e que continuam com o valor de antes — o usuário trocou,
     * ninguém atribuiu. Nome do campo => rótulo e tabela.
     *
     * @return array<string, array{label: string, table: string}>
     */
    private function _settleGuardedTyped(): array
    {
        $notStored = [];
        foreach ($this->_guardedTyped as $name => $entry) {
            $record = $entry['record'];
            // O registro não foi gravado (Salvar com erro, código que não grava)
            // ou outro registro aceitou o campo: não é este o aviso.
            if (!$entry['committed'] || isset($this->_storedNow[$name]) || isset($this->_assignedNow[$name])
                || !$record->exists || $record->isDirty()) {
                continue;
            }
            if (!self::_sameColumnValue($entry['before'], $record->getRawOriginal($name), [])) {
                continue;   // o código gravou alguma coisa na coluna
            }
            $notStored[$name] = ['label' => $entry['label'], 'table' => $entry['table']];
        }
        $this->_guardedTyped = [];

        return $notStored;
    }

    /**
     * Coluna de lista (cast `array`/`json`/`collection`…) e o que a tela
     * mandou: a mesma seleção? A coluna guarda `["a","b"]` e a seleção
     * múltipla manda `b,a` (ou o JSON) — comparados como texto, pareciam
     * diferentes e o Salvar avisava "Valor não gravado" com tudo gravado
     * (fórum #174). A ordem e os repetidos não contam.
     *
     * null = não é coluna de lista (ou não dá para ler como lista): vale a
     * comparação de _sameColumnValue().
     */
    private static function _sameListValue(\Illuminate\Database\Eloquent\Model $record, string $name, mixed $posted): ?bool
    {
        $cast = (string) ($record->getCasts()[$name] ?? '');
        $listCasts = ['array', 'json', 'collection', 'object', 'encrypted:array', 'encrypted:collection', 'encrypted:json', 'encrypted:object'];
        $classCasts = [
            \Illuminate\Database\Eloquent\Casts\AsArrayObject::class,
            \Illuminate\Database\Eloquent\Casts\AsCollection::class,
            \Illuminate\Database\Eloquent\Casts\AsEncryptedArrayObject::class,
            \Illuminate\Database\Eloquent\Casts\AsEncryptedCollection::class,
        ];
        $castClass = explode(':', $cast, 2)[0];
        if (!in_array(strtolower($cast), $listCasts, true) && !in_array($castClass, $classCasts, true)) {
            return null;
        }

        $asList = static function (mixed $v): ?array {
            if ($v instanceof \Illuminate\Support\Collection) {
                $v = $v->all();
            } elseif ($v instanceof \ArrayObject) {
                $v = $v->getArrayCopy();
            } elseif ($v instanceof \stdClass) {
                $v = (array) $v;
            }
            if ($v === null) {
                return [];
            }
            if (!is_array($v) || !array_is_list($v)) {
                return null;
            }
            $keys = [];
            foreach ($v as $item) {
                if (!is_scalar($item)) {
                    return null;
                }
                $item = trim((string) $item);
                if ($item !== '') {
                    $keys[$item] = true;
                }
            }
            $keys = array_map('strval', array_keys($keys));
            sort($keys, SORT_STRING);

            return $keys;
        };

        try {
            $before = $asList($record->getOriginal($name));
        } catch (\Throwable) {
            return null;   // valor guardado que o cast não lê (cifra trocada, JSON quebrado)
        }
        if (is_string($posted) && in_array(substr(ltrim($posted), 0, 1), ['[', '{'], true)) {
            $decoded = json_decode($posted, true);
            $after   = is_array($decoded) ? $asList($decoded) : null;
        } else {
            $after = $asList(self::selectionKeys($posted, ','));
        }
        if ($before === null || $after === null) {
            return null;
        }

        return $before === $after;
    }

    /**
     * `$a` e `$b` são o mesmo valor de coluna? — número pelo valor (10.5 ×
     * 10.50), data pelo instante (com ou sem os segundos), interruptor pelo
     * ligado/desligado, texto sem os espaços das pontas.
     *
     * @param array<string,mixed> $props props do campo no schema do formulário
     */
    private static function _sameColumnValue(mixed $a, mixed $b, array $props): bool
    {
        if (in_array((string) ($props['type'] ?? ''), ['switch', 'checkbox'], true)) {
            $off = ['', '0', 'false', 'f', 'off', 'n', strtolower(trim((string) ($props['value_off'] ?? '')))];
            $on  = static fn (mixed $v): bool => !in_array(strtolower(trim(is_scalar($v) ? (string) $v : '')), $off, true);

            return $on($a) === $on($b);
        }

        $empty = static fn (mixed $v): bool => $v === null || (is_string($v) && trim($v) === '');
        if ($empty($a) || $empty($b)) {
            return $empty($a) && $empty($b);
        }
        if (is_bool($a) || is_bool($b)) {
            return (bool) filter_var($a, FILTER_VALIDATE_BOOLEAN) === (bool) filter_var($b, FILTER_VALIDATE_BOOLEAN);
        }
        if (!is_scalar($a) || !is_scalar($b)) {
            return $a == $b;
        }
        $x = trim((string) $a);
        $y = trim((string) $b);
        if ($x === $y) {
            return true;
        }
        if (is_numeric($x) && is_numeric($y)) {
            return abs((float) $x - (float) $y) <= 1e-9 * max(1.0, abs((float) $x), abs((float) $y));
        }
        $date = '/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}(:\d{2}(\.\d+)?)?)?/';
        if (preg_match($date, $x) && preg_match($date, $y)) {
            $tx = strtotime($x);
            $ty = strtotime($y);

            return $tx !== false && $ty !== false && abs($tx - $ty) < 60;
        }

        return false;
    }

    /**
     * Antes do `fill()` de uma linha de detalhe: as colunas da lista em que o
     * usuário digita, com valor, que o Model da linha vai descartar porque não
     * são coluna da tabela dele. Só aviso — a lista não tem âncora do gerador,
     * e uma coluna calculada na tela é coisa comum.
     *
     * Com gancho de gravação (`onSaveDetail`) nada é dito: o gancho recebe a
     * linha inteira, e é ele quem sabe o que fazer com a coluna.
     *
     * @param array<string,mixed> $values o que vai para o `fill()` da linha
     */
    private function _rowColumnsWithoutColumn(string $detailName, \Illuminate\Database\Eloquent\Model $instance, array $values, bool $hasHook): void
    {
        $typed = $this->_known[self::DECLARED]['d'][$detailName]['t'] ?? null;
        if ($hasHook || $detailName === '' || !is_array($typed) || !$this->_notesNotStored() || $instance->totallyGuarded()) {
            return;
        }

        $marked  = (array) ($this->_known[self::DECLARED]['o'] ?? []);
        $columns = null;
        foreach ($values as $column => $value) {
            $column = (string) $column;
            if (!isset($typed[$column]) || isset($marked[$column]) || isset($this->_notStored['rows'][$detailName][$column])
                || $instance->isFillable($column)
                || !is_scalar($value) || is_bool($value) || trim((string) $value) === ''
                || ($value === '0' && MadFormRegistry::isBoolColumn($detailName, $column))) {
                continue;
            }
            $columns ??= $this->_tableColumns($instance) ?? false;
            if ($columns === false) {
                return;
            }
            if (isset($columns[strtolower($column)]) || self::_modelKnows($instance, $column)
                || $this->_screenUses($column) !== false) {
                continue;
            }
            $this->_notStored['rows'][$detailName][$column] = (string) $instance->getTable();
        }
    }

    /** Pista no log para quem cuida do sistema: o que não foi gravado, em qual tela (nunca o valor). */
    private static function _logNotStored(string $what, string $table): void
    {
        $screen = MadFormRegistry::actingScreen();
        $tela   = is_object($screen) ? (string) preg_replace('/@anonymous.*$/s', '@anonymous', $screen::class) : '-';
        $msg    = sprintf(
            '[MadForm] %s de %s recebeu valor do usuário e NÃO foi gravado: não é coluna de "%s" e a tela não usa o valor.'
            . ' Ligue o campo a uma coluna, ou, se ele é só de tela, declare: screen-only na tag ou $this->form->screenOnly(\'...\') no mount().',
            $what,
            $tela,
            $table,
        );
        try {
            function_exists('logger') ? logger()->warning($msg) : error_log($msg);
        } catch (\Throwable) {
            error_log($msg);
        }
    }

    /** Pista no log: coluna trocada pelo usuário que o registro não aceita da tela e que o código não gravou (nunca o valor). */
    private static function _logGuardedNotStored(string $column, string $table): void
    {
        $screen = MadFormRegistry::actingScreen();
        $tela   = is_object($screen) ? (string) preg_replace('/@anonymous.*$/s', '@anonymous', $screen::class) : '-';
        $msg    = sprintf(
            '[MadForm] campo "%s" de %s recebeu valor do usuário e NÃO foi gravado: a coluna existe em "%s", mas o Model não a aceita da tela'
            . ' ($fillable/$guarded, ou é chave/coluna de controle) e o código não a atribuiu. Acrescente-a ao $fillable,'
            . ' atribua no código, ou deixe o campo somente leitura.',
            $column,
            $tela,
            $table,
        );
        try {
            function_exists('logger') ? logger()->warning($msg) : error_log($msg);
        } catch (\Throwable) {
            error_log($msg);
        }
    }

    /** O aviso (diálogo) do que o usuário digitou e este Salvar não gravou, ou null se não há o que avisar. */
    private function _notStoredNoticeOp(): ?array
    {
        // A tela que leu o formulário inteiro pode ter gravado o campo por
        // conta própria: não dá para afirmar que ele não foi gravado (fw#473).
        $fields  = $this->_readAllNow ? [] : $this->_notStored['fields'];
        $rows    = $this->_notStored['rows'];
        $guarded = $this->_settleGuardedTyped();
        $this->_notStored = ['fields' => [], 'rows' => []];
        if (!$fields && !$rows && !$guarded) {
            return null;
        }

        $and  = ' ' . self::_text('mad.detail.and', [], 'e') . ' ';
        $list = static function (array $items) use ($and): string {
            $last = array_pop($items);

            return $items ? implode(', ', $items) . $and . $last : (string) $last;
        };

        foreach ($fields as $name => $field) {
            self::_logNotStored(sprintf('campo "%s"', $name), $field['table']);
        }
        foreach ($rows as $detail => $columns) {
            foreach ($columns as $column => $table) {
                self::_logNotStored(sprintf('coluna "%s" da lista "%s"', $column, $detail), $table);
            }
        }
        foreach ($guarded as $name => $field) {
            self::_logGuardedNotStored($name, $field['table']);
        }

        $parts = [];
        if ($fields) {
            $names = array_values(array_unique(array_column($fields, 'label')));
            $table = (string) (reset($fields)['table'] ?? '');
            $parts[] = count($names) === 1
                ? self::_text('mad.form.not_stored_field_one', ['fields' => $list($names), 'table' => $table], 'O que foi digitado em :fields não foi gravado: o campo não está ligado a nenhuma coluna da tabela :table.')
                : self::_text('mad.form.not_stored_field_many', ['fields' => $list($names), 'table' => $table], 'O que foi digitado em :fields não foi gravado: os campos não estão ligados a nenhuma coluna da tabela :table.');
        }
        if ($guarded) {
            $names = array_values(array_unique(array_column($guarded, 'label')));
            $table = (string) (reset($guarded)['table'] ?? '');
            $parts[] = count($names) === 1
                ? self::_text('mad.form.not_stored_guarded_one', ['fields' => $list($names), 'table' => $table], 'O que foi digitado em :fields não foi gravado: a tabela :table não aceita essa alteração por esta tela.')
                : self::_text('mad.form.not_stored_guarded_many', ['fields' => $list($names), 'table' => $table], 'O que foi digitado em :fields não foi gravado: a tabela :table não aceita essas alterações por esta tela.');
        }
        foreach ($rows as $detail => $columns) {
            // No aviso vão os rótulos da tela (a coluna e a lista), quando ela os tem.
            $entry  = (array) ($this->_known[self::DECLARED]['d'][$detail] ?? []);
            $names  = array_map(
                static fn ($column) => is_string($entry['t'][$column] ?? null) ? $entry['t'][$column] : (string) $column,
                array_keys($columns),
            );
            $table  = (string) reset($columns);
            $detail = is_string($entry['tl'] ?? null) ? $entry['tl'] : (string) $detail;
            $parts[] = count($names) === 1
                ? self::_text('mad.form.not_stored_column_one', ['columns' => $list($names), 'list' => $detail, 'table' => $table], 'Na lista :list, o que foi digitado em :columns não foi gravado: a coluna não existe na tabela :table.')
                : self::_text('mad.form.not_stored_column_many', ['columns' => $list($names), 'list' => $detail, 'table' => $table], 'Na lista :list, o que foi digitado em :columns não foi gravado: as colunas não existem na tabela :table.');
        }
        $parts[] = self::_text('mad.form.not_stored_tail', [], 'O restante foi salvo. Avise o administrador do sistema.');

        return [
            'op'      => 'alert',
            'message' => implode(' ', $parts),
            'type'    => 'warning',
            'title'   => self::_text('mad.form.not_stored_title', [], 'Valor não gravado'),
            // Vai para baixo da mensagem da própria tela: ver settleNoticeTails().
            'notice'  => true,
        ];
    }

    // ── Campos gravados na PRÓPRIA coluna do registro ─────────────────────────
    //
    // Na coluna não há linha por item: "o que a tela mostrou" (a base em
    // `$_known`) é comparado com o que está na coluna na hora do Salvar. O que
    // outra aba gravou nesse meio tempo não é desta tela — e fica.

    /** Tipos de campo de seleção múltipla que gravam a lista na coluna (por vírgula). */
    private const COLUMN_SELECTION_TYPES = ['checkbox-group', 'db-checkbox-group', 'checklist', 'multi-search', 'db-multi-search'];

    /** O campo é uma seleção múltipla gravada na própria coluna? (`mode="table"` vai para outra tabela; `manual`, o código da tela grava.) */
    private static function _isColumnSelection(string $type, array $props): bool
    {
        return in_array($type, self::COLUMN_SELECTION_TYPES, true)
            && !in_array(($props['mode'] ?? ''), ['table', 'manual'], true);
    }

    /** Chave do registro que JÁ existe no banco — null para o registro novo (ou o que não é Model). */
    private static function _existingKey(object $record): int|string|null
    {
        if (!$record instanceof \Illuminate\Database\Eloquent\Model || !$record->exists) {
            return null;
        }
        $key = $record->getKey();

        return (is_int($key) || (is_string($key) && $key !== '')) ? $key : null;
    }

    /**
     * Seleção múltipla gravada na própria coluna — por DIFERENÇA, item a item,
     * sobre o que está na coluna agora:
     *
     *   - sai o item que este formulário entregou marcado (`$_known`) e que não
     *     voltou no POST: o que a tela mostrou e o usuário desmarcou;
     *   - entra, no fim, a marca que ainda não está na coluna;
     *   - o resto fica onde está, na ordem em que está.
     *
     * Antes a coluna recebia o que veio no POST. O item marcado que a lista de
     * opções não mostra (opção inativa, lista filtrada, opção que não carregou)
     * não é desenhado, não volta no POST — e saía da coluna em qualquer Salvar.
     * E a aba que ficou aberta tirava o que outra aba tinha marcado depois.
     *
     * Se nada muda, a coluna não é regravada (fica com o texto que tinha).
     * Marca que este formulário entregou e que não está mais na coluna foi
     * desmarcada por outra aba (ou outra pessoa) depois: não volta, e o
     * usuário é avisado.
     *
     * Sem base (registro novo, tela aberta antes desta versão, tela que não diz
     * qual registro tem aberto): vale o que veio no POST, como sempre valeu —
     * gravado como lista separada, nunca no formato do navegador (`["1"]`).
     *
     * Só entra aqui a seleção que veio do NAVEGADOR, e só quando o campo é uma
     * coluna do registro. O valor que o código da tela pôs no formulário e o
     * campo que não é coluna (a tela grava a seleção por conta própria) seguem
     * como sempre. O campo que não veio neste request só entra quando a tela o
     * declarou (`$fromState`): a seleção é a que o formulário guarda, de uma
     * ação anterior ou de quando a tela abriu.
     *
     * A coluna é gravada com o separador do campo (`separator`): é com ele que
     * o campo a lê.
     *
     * @param array<string,mixed> $dataArray campos que vão para o registro (por referência)
     */
    private function _mergeColumnSelection(object $record, string $fieldName, array $props, array &$dataArray, bool $fromState = false): void
    {
        $separator = (string) ($props['separator'] ?? '');
        $separator = $separator !== '' ? $separator : ',';
        $value     = $this->fields[$fieldName] ?? [];
        $json      = is_string($value) && str_starts_with(trim($value), '[');
        $list      = $json ? json_decode(trim($value), true) : $value;
        if (($json && !is_array($list)) || (is_array($list) && array_filter($list, static fn ($v): bool => !is_scalar($v) && $v !== null) !== [])) {
            // Lista aninhada ou JSON quebrado não é uma seleção: a coluna fica como está.
            unset($dataArray[$fieldName]);

            return;
        }
        $posted = self::selectionKeys($value, $separator);

        $sent = $_POST['mad_model'] ?? null;
        if (is_array($sent) && array_key_exists($fieldName, $sent)) {
            // Veio agora: o código da tela não trocou o valor depois.
            if (self::selectionKeys($sent[$fieldName], $separator) !== $posted) {
                return;
            }
        } elseif (!$fromState || isset($this->_assignedNow[$fieldName])) {
            return;
        }
        if ($record instanceof \Illuminate\Database\Eloquent\Model
            && $record->exists
            && (!$record->isFillable($fieldName) || !array_key_exists($fieldName, $record->getAttributes()))) {
            return;
        }

        $parentId = self::_existingKey($record);
        $known    = $parentId !== null ? $this->_knownFor($fieldName, $parentId) : null;

        if ($known === null) {
            // A coluna passa a ter exatamente o que veio: é o que a tela tem.
            if (!is_array($dataArray[$fieldName] ?? null)) {
                $dataArray[$fieldName] = implode($separator, $posted);
            }
            $this->_baseUpdate($fieldName, array_fill_keys($posted, ''), $parentId === null ? $posted : []);

            return;
        }

        $raw         = $record->$fieldName ?? null;
        $current     = self::selectionKeys($raw, $separator);
        $unconfirmed = (array) ($this->_known[$fieldName]['u'] ?? []);
        $postedSet   = array_fill_keys($posted, true);
        $currentSet  = array_fill_keys($current, true);

        // 1) Sai o que a tela entregou marcado e não voltou.
        $final = [];
        foreach ($current as $key) {
            if (array_key_exists($key, $known) && !isset($postedSet[$key])) {
                continue;
            }
            $final[] = $key;
        }

        // 2) Entra a marca que ainda não está na coluna.
        $pending = [];   // marcas incluídas agora (ou ainda não confirmadas)
        $gone    = 0;    // marcas que outra tela já tinha desmarcado
        foreach ($posted as $key) {
            if (isset($currentSet[$key])) {
                if (isset($unconfirmed[$key])) {
                    $pending[] = $key;
                }
                continue;
            }
            // A tela (desatualizada) ainda mostra marcado o que outra aba, ou
            // outra pessoa, já desmarcou: quem desmarcou por último decidiu. A
            // marca que nasceu num Salvar desfeito nunca foi gravada — essa entra.
            if (array_key_exists($key, $known) && !isset($unconfirmed[$key])) {
                $gone++;
                continue;
            }
            $final[]   = $key;
            $pending[] = $key;
        }

        // A marca que entra agora tem de ser de um item que quem salva enxerga
        // (campo sobre tabela) — antes do aviso abaixo e de qualquer escrita.
        $this->_guardSelectionSource($fieldName, array_values(array_diff($final, $current)));
        $this->_selectionChecked[$fieldName] = true;

        if ($gone > 0) {
            $label = trim((string) ($props['label'] ?? ''));
            $this->warnChildRowsGone([], [], [$label !== '' ? $label : $fieldName => $gone]);
        }

        if ($final === $current) {
            // Nada mudou: a coluna não é regravada.
            unset($dataArray[$fieldName]);
        } elseif (is_array($raw)) {
            // Coluna que o Model lê como lista (`casts`): recebe a lista.
            if ($record instanceof \Illuminate\Database\Eloquent\Model && $record->isFillable($fieldName)) {
                $record->$fieldName = $final;
            }
            unset($dataArray[$fieldName]);
        } elseif (is_string($raw) && str_starts_with(ltrim($raw), '[')) {
            // Coluna gravada como lista JSON: continua no formato em que estava.
            $dataArray[$fieldName] = json_encode(array_map('strval', $final), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            $dataArray[$fieldName] = implode($separator, $final);
        }

        // A tela não é redesenhada depois do Salvar: ela continua mostrando o
        // que mandou — inclusive o que outra tela desmarcou, que seguirá vindo
        // a cada Salvar até ela ser recarregada.
        $this->_baseUpdate($fieldName, array_fill_keys($posted, ''), $pending);
    }

    // ── Seleção múltipla sobre tabela: a marca nova é de quem salva? ─────────
    //
    // O campo de seleção múltipla sobre uma tabela (grupo de caixas, select
    // com caixas, multi busca, checklist) só lista o que a pessoa logada
    // enxerga: a consulta do Model das opções carrega o escopo de unidade, de
    // empresa e de visibilidade de usuários. Mas a coluna que guarda a lista
    // por vírgula não é chave estrangeira — o `rules()` do Model não tem regra
    // `exists` para ela —, e o Salvar acrescentava à coluna qualquer número que
    // viesse na requisição.
    //
    // A tela anota, no estado cifrado (`$_known[DECLARED]['q']`), de que Model
    // e de que coluna-chave saem as opções de cada um desses campos, e o Salvar
    // confere na MESMA consulta as marcas que vão ENTRAR. A anotação não vai no
    // formulário `__mad_form`: ele é o navegador quem devolve, e dá para
    // omiti-lo ou trocá-lo pelo de outra tela.
    //
    //   - o que a coluna já tem fica: o registro pode apontar, de antes, para um
    //     item que quem edita não enxerga, e salvar sem mexer nele não é recusado;
    //   - o filtro da tag (`:filters`, `depends-on`) não é reaplicado: confere-se
    //     o que o Model deixa a pessoa ver, como a regra `exists` de uma chave;
    //   - campo com `:query` própria ou com opções fixas não tem Model a
    //     conferir: a marca nova tem de estar entre as opções que a TELA
    //     ofereceu (`o`, ou `oh` com a impressão de cada chave quando a lista é
    //     grande) — a lista fixa, o que a consulta própria carregou ao desenhar
    //     o campo, ou o que o código trocou com `setItems()`. A multi busca com
    //     `:query` carrega as opções enquanto a pessoa digita: ali a anotação é a
    //     consulta compilada (`qs` + `qb`, conexão `qc`), refeita no Salvar;
    //   - o valor que o CÓDIGO da tela atribui neste request (`set()`,
    //     `fill([...])`, os extras do `save()`) não passa por aqui.

    /**
     * Um campo de seleção múltipla foi desenhado: de onde saem as opções dele.
     *
     *   - `model` (+ `key`): o Model das opções, consultado no Salvar;
     *   - `query` (+ `key`): a consulta própria (`:query`) da multi busca,
     *     compilada agora e refeita no Salvar;
     *   - `offered` (+ `records`): as chaves das opções que a tela oferece —
     *     `records` é a coluna da chave quando as opções são registros
     *     (checklist), para o `setItems()` saber ler a lista nova. Só vale
     *     quando o HTML for entregue (renderDelivered): o render de uma ação
     *     com resposta parcial não muda o que a tela está mostrando, e não
     *     desfaz o que o `setItems()` trocou. `offered` nulo: as opções são
     *     carregadas depois (MadFormRegistry::offered);
     *   - vazio: nada a conferir (a opção nasce no navegador, "manual").
     *
     * @internal chamado por MadFormRegistry::register() e MadFormRegistry::offered()
     *
     * @param array{model?: string, key?: string, query?: mixed, offered?: list<int|string>|null, records?: string} $source
     */
    public function declareOptionsSource(string $name, array $source, string $separator = ''): void
    {
        if ($name === '' || $this->_openedBefore) {
            return;
        }
        // Campo de um valor no editor de um detalhe: a chave da linha é
        // conferida pelas regras de referência do Model e pelo escopo dele
        // (ReferenceGuard, ScopedReferences), não pela fonte do campo.
        if (!empty($source['one']) && $this->_editorScope !== null) {
            return;
        }
        // Campo do editor de um detalhe: as opções valem para a coluna da LINHA.
        if ($this->_editorScope !== null) {
            $this->_declareEditorSource($this->_editorScope, $name, $source, $separator);

            return;
        }
        if (array_key_exists('offered', $source)) {
            if (is_array($source['offered'])) {
                $entry = self::_offeredEntry($source['offered'], (string) ($source['records'] ?? ''), $separator);
                // Lista fixa de um campo de UM valor (`<mad-select-field>`,
                // `<mad-radio-field>`): o valor escolhido é conferido nela
                // (fw#531). Vale toda lista que o servidor desenhou para o
                // campo — também a de um trecho redesenhado por `->html()`,
                // que não passa pelo renderDelivered(): todas são opções que
                // a tela ofereceu, nenhuma veio do navegador.
                if (!empty($source['one'])) {
                    $this->_openDeclared();
                    $this->_known[self::DECLARED]['q'][$name] = self::_offeredUnion($this->_known[self::DECLARED]['q'][$name] ?? null, $entry);

                    return;
                }
                $this->_renderingOffered[$name] = $entry;
            }

            return;
        }

        $entry = null;
        $key   = trim((string) ($source['key'] ?? ''));
        $model = trim((string) ($source['model'] ?? ''));
        if (\Mad\Database\QuerySource::isQuery($source['query'] ?? null)) {
            $entry = self::_queryEntry($source['query']);
        } elseif ($model !== '') {
            $entry = ['m' => $model];
        }
        if ($entry === null) {
            // A tela passou a desenhar o campo com outra fonte.
            unset($this->_known[self::DECLARED]['q'][$name]);
            if (($this->_known[self::DECLARED]['q'] ?? null) === []) {
                unset($this->_known[self::DECLARED]['q']);
            }

            return;
        }

        $this->_openDeclared();
        if ($key !== '' && $key !== 'id') {
            $entry['k'] = $key;
        }
        if ($separator !== '' && $separator !== ',') {
            $entry['s'] = $separator;
        }
        // O campo mostra a lista que o código põe com `setItems()` no lugar da
        // do Model (DB Checklist, DB Checkbox Group): o Salvar confere a marca
        // nova nela também (_outsideCodeList, fórum #512).
        if (!empty($source['codeList']) && isset($entry['m']) && empty($source['one'])) {
            $entry['cl'] = 1;
        }
        if (!empty($source['one'])) {
            $entry = self::_singleEntry($entry, $source);
            // Hierarquia sem `parent-selectable` (fórum #492): a conta pai
            // aparece na árvore, mas não é escolha — o Salvar confere de novo.
            $pc = \Mad\Form\TreeOptions::column($source['parentColumn'] ?? '');
            if ($pc !== '') {
                $entry['pc'] = $pc;
            }
            // Por código (fórum #502): a conta com filho sai do código.
            $tc = is_array($source['treeCode'] ?? null) ? $source['treeCode'] : [];
            $cc = \Mad\Form\TreeOptions::column($tc['c'] ?? '');
            $cm = \Mad\Form\TreeCodeMask::parse($tc['m'] ?? '');
            if ($pc === '' && $cc !== '' && $cm !== null) {
                $entry['cc'] = $cc;
                $entry['cm'] = $cm->mask();
            }
            // "Pode ser escolhida quando" (fórum #502): a regra decide quem entra.
            $sw = \Mad\Form\TreeOptions::ruleFrom($source['treeSelectable'] ?? null);
            if ($sw !== null) {
                $entry['sw'] = $sw;
            }
        }
        $this->_known[self::DECLARED]['q'][$name] = $entry;
    }

    /**
     * A anotação de um campo de UM valor sobre tabela (combo, busca única,
     * rádio): marcada com `one`, e — quando a fonte é o Model — com o filtro
     * da tag (`f`, os `:filters` como a tela os avaliou) e a cascata (`dp` =
     * campo pai, `dc` = coluna do Model filtrada por ele). O valor novo tem de
     * estar na lista que o campo mostraria (fw#531): o filtro que esconde o
     * profissional inativo vale também para quem altera a requisição.
     *
     * Filtro que não cabe no estado (objeto, closure) fica de fora: o campo
     * segue conferido só no Model, como uma regra `exists`.
     *
     * @param  array<string,mixed> $entry
     * @param  array<string,mixed> $source
     * @return array<string,mixed>
     */
    private static function _singleEntry(array $entry, array $source): array
    {
        $entry['one'] = 1;
        if (!isset($entry['m'])) {
            return $entry;
        }
        $filters = $source['filters'] ?? null;
        if (is_array($filters) && $filters !== [] && self::_plainFilters($filters)) {
            $entry['f'] = array_values($filters);
        }
        $parent = trim((string) ($source['dependsOn'] ?? ''));
        // Pai como caminho de relação (`{estado->pais_id}`) não é campo do
        // formulário: a cascata não é conferida.
        if ($parent !== '' && !str_contains($parent, '->') && !str_contains($parent, '{')) {
            $column = trim((string) ($source['dependsColumn'] ?? ''));
            $entry['dp'] = $parent;
            $entry['dc'] = $column !== '' ? $column : $parent;
        }

        return $entry;
    }

    /** Os `:filters` são só triplas de valores simples (cabem no estado e voltam iguais)? */
    private static function _plainFilters(array $filters): bool
    {
        foreach ($filters as $filter) {
            if (!is_array($filter)) {
                return false;
            }
            foreach ($filter as $part) {
                if (is_array($part)) {
                    foreach ($part as $item) {
                        if ($item !== null && !is_scalar($item)) {
                            return false;
                        }
                    }
                } elseif ($part !== null && !is_scalar($part)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * A fonte das opções de uma seleção múltipla do editor de um detalhe, no
     * formato de `@fields.q`: o Model (+ chave), a consulta própria compilada,
     * ou as chaves que o campo oferece. Vale para a linha inteira do render —
     * o editor é redesenhado junto com a tela.
     *
     * @param array<string,mixed> $source
     */
    private function _declareEditorSource(string $detail, string $name, array $source, string $separator): void
    {
        $entry = null;
        if (array_key_exists('offered', $source)) {
            if (!is_array($source['offered'])) {
                return;   // as opções são carregadas depois (MadFormRegistry::offered)
            }
            $entry = self::_offeredEntry($source['offered'], (string) ($source['records'] ?? ''), $separator);
        } else {
            $key   = trim((string) ($source['key'] ?? ''));
            $model = trim((string) ($source['model'] ?? ''));
            if (\Mad\Database\QuerySource::isQuery($source['query'] ?? null)) {
                $entry = self::_queryEntry($source['query']);
            } elseif ($model !== '') {
                $entry = ['m' => $model];
            }
            if ($entry !== null && $key !== '' && $key !== 'id') {
                $entry['k'] = $key;
            }
            if ($entry !== null && $separator !== '' && $separator !== ',') {
                $entry['s'] = $separator;
            }
        }
        if ($entry === null) {
            unset($this->_editorSources[$detail][$name]);

            return;
        }
        $this->_editorSources[$detail][$name] = $entry;
    }

    /**
     * @var array<string, array<string,mixed>> opções que o render em curso
     *      oferece, por campo (ver declareOptionsSource). Não serializado.
     */
    private array $_renderingOffered = [];

    /** Até quantas chaves oferecidas viajam como texto no estado; acima, só a impressão de cada uma. */
    private const OFFERED_PLAIN = 300;

    /**
     * A anotação das opções oferecidas: as chaves (`o`) ou a impressão delas
     * (`oh`), a coluna da chave nos registros (`r`) e o separador (`s`).
     *
     * @param  iterable<mixed> $keys
     * @return array<string,mixed>
     */
    private static function _offeredEntry(iterable $keys, string $records = '', string $separator = ''): array
    {
        $plain = [];
        foreach ($keys as $key) {
            if (is_scalar($key) && !is_bool($key) && (string) $key !== '') {
                $plain[(string) $key] = true;
            }
        }
        $plain = array_map('strval', array_keys($plain));

        $entry = count($plain) > self::OFFERED_PLAIN
            ? ['oh' => array_map([ReferenceGuard::class, 'offeredPrint'], $plain)]
            : ['o' => $plain];
        if ($records !== '') {
            $entry['r'] = $records;
        }
        if ($separator !== '' && $separator !== ',') {
            $entry['s'] = $separator;
        }

        return $entry;
    }

    /**
     * A anotação de um campo de um valor com lista fixa somada à lista que o
     * render em curso desenhou (`one` + `o`/`oh`). Anotação de outra fonte
     * (a tag passou a ser outra) é trocada.
     *
     * @param  mixed               $old
     * @param  array<string,mixed> $new
     * @return array<string,mixed>
     */
    private static function _offeredUnion(mixed $old, array $new): array
    {
        $plain  = (array) ($new['o'] ?? []);
        $prints = (array) ($new['oh'] ?? []);
        if (is_array($old) && !empty($old['one']) && (isset($old['o']) || isset($old['oh']))) {
            $plain  = [...(array) ($old['o'] ?? []), ...$plain];
            $prints = [...(array) ($old['oh'] ?? []), ...$prints];
        }
        $entry = self::_offeredEntry($plain);
        if ($prints !== []) {
            $entry['oh'] = array_values(array_unique([...$prints, ...(array) ($entry['oh'] ?? [])]));
        }
        $entry['one'] = 1;

        return $entry;
    }

    /**
     * A consulta própria das opções, compilada como a tela a montou (escopos de
     * unidade, empresa e exclusão lógica inclusos). Null quando ela não cabe no
     * estado — um parâmetro que não é texto, número ou data: o campo segue sem
     * conferência, como antes.
     *
     * @return array<string,mixed>|null
     */
    private static function _queryEntry(mixed $query): ?array
    {
        try {
            [$sql, $bindings] = \Mad\Database\QuerySource::compileSql($query);
            $connection = (string) (\Mad\Database\QuerySource::connectionName($query) ?? '');
        } catch (\Throwable) {
            return null;
        }

        $values = [];
        foreach ($bindings as $binding) {
            if ($binding instanceof \DateTimeInterface) {
                $binding = $binding->format('Y-m-d H:i:s');
            } elseif ($binding instanceof \BackedEnum) {
                $binding = $binding->value;
            } elseif (is_bool($binding)) {
                $binding = (int) $binding;
            }
            if ($binding !== null && !is_scalar($binding)) {
                return null;
            }
            $values[] = $binding;
        }

        $entry = ['qs' => $sql];
        if ($values !== []) {
            $entry['qb'] = $values;
        }
        if ($connection !== '') {
            $entry['qc'] = $connection;
        }

        return $entry;
    }

    /**
     * O `setItems()` trocou as opções de um campo cuja lista é a que a tela
     * oferece: a marca nova passa a ser conferida na lista nova.
     *
     * @param array<int|string,mixed> $items
     */
    private function _offeredChanged(string $field, array $items): void
    {
        $entry = $this->_known[self::DECLARED]['q'][$field] ?? null;
        // Campo de um valor (`one`): a lista do setItems() é lida na hora do
        // Salvar (_outsideSingle), a anotação fica como está.
        if (!is_array($entry) || isset($entry['m']) || isset($entry['one']) || $this->_openedBefore) {
            return;
        }
        $records = (string) ($entry['r'] ?? '');
        if ($records !== '') {
            $keys = [];
            foreach ($items as $item) {
                $value = is_array($item) ? ($item[$records] ?? null) : (is_object($item) ? ($item->$records ?? null) : null);
                $keys[] = $value;
            }
        } else {
            $keys = array_keys(\Mad\Support\MadItems::normalize($items));
        }
        $this->_known[self::DECLARED]['q'][$field] = self::_offeredEntry($keys, $records, (string) ($entry['s'] ?? ''));
        unset($this->_renderingOffered[$field]);
    }

    /**
     * Confere, de cada seleção múltipla sobre tabela que a TELA declarou, as
     * marcas que este Salvar vai acrescentar à coluna: o que está em
     * `$dataArray` menos o que o registro já tem.
     *
     * Roda pelo estado da tela, depois do laço do formulário recebido: sem o
     * `__mad_form` (ou com o de outra tela) aquele laço não reconhece o campo,
     * e o valor ia para a coluna como veio. Vale também para o valor que ficou
     * no formulário de uma requisição anterior.
     *
     * @param array<string,mixed> $dataArray campos que vão para o registro
     *
     * @throws ReferenceViolation marca de um item que quem salva não enxerga
     */
    private function _guardColumnSelections(object $record, array $dataArray): void
    {
        foreach ((array) ($this->_known[self::DECLARED]['q'] ?? []) as $name => $source) {
            $name = (string) $name;
            // Já conferido pelo _mergeColumnSelection (ele sabe exatamente o
            // que entra), ou campo que não é coluna deste registro (a seleção
            // em outra tabela, a que o código da tela grava por conta própria).
            if (!is_array($source) || isset($this->_selectionChecked[$name])
                || ($record instanceof \Illuminate\Database\Eloquent\Model && !$record->isFillable($name))) {
                continue;
            }
            if (!empty($source['one'])) {
                $this->_guardSingleSource($record, $name, $source, $dataArray);
                continue;
            }
            // Sem valor a gravar ou valor em lista (o `fill()` não grava lista
            // em coluna): nenhuma marca entra.
            $entering = [];
            if (array_key_exists($name, $dataArray) && !is_array($dataArray[$name])) {
                // O que vai para a coluna sai com o separador da tag (ou em
                // JSON); o que está nela pode estar por vírgula, de antes.
                $raw       = $record->$name ?? null;
                $current   = self::selectionKeys($raw);
                $separator = is_string($source['s'] ?? null) && $source['s'] !== '' ? $source['s'] : ',';
                if ($separator !== ',') {
                    $current = array_merge($current, self::selectionKeys($raw, $separator));
                }
                $entering = array_values(array_diff(self::selectionKeys($dataArray[$name], $separator), $current));
            }
            $this->_guardSelectionSource($name, $entering);
        }
    }

    /**
     * Campo de UM valor sobre tabela (combo, busca única, rádio) gravado na
     * coluna do registro: o valor NOVO tem de estar na lista que o campo
     * mostraria a quem salva — o Model com os escopos dele, o filtro da tag e
     * a cascata, a consulta própria (`:query`) ou a lista que o código pôs com
     * `setItems()` (fw#531). O número que chega no Salvar é dado do navegador:
     * trocá-lo pelo de um paciente de outra empresa, ou de um profissional
     * inativo que o filtro esconde, gravava.
     *
     * Só o valor que MUDA em relação ao registro é conferido: ele pode
     * apontar, de antes, para um item que hoje está fora da lista, e salvar
     * sem mexer nele continua valendo. O que o código da tela atribui neste
     * request (`set()`, `fill([...])`, os extras do `save()`) não passa por
     * aqui — e a rede do Model (ScopedReferences) continua valendo para tudo.
     *
     * @param array<string,mixed> $source    a anotação do campo (`$_known[DECLARED]['q']`, com `one`)
     * @param array<string,mixed> $dataArray campos que vão para o registro
     *
     * @throws ReferenceViolation
     */
    private function _guardSingleSource(object $record, string $name, array $source, array $dataArray): void
    {
        if (!array_key_exists($name, $dataArray) || isset($this->_assignedNow[$name])) {
            return;
        }
        $value = $dataArray[$name];
        if (!is_scalar($value) || is_bool($value) || trim((string) $value) === '') {
            return;
        }
        $value   = (string) $value;
        $current = $record instanceof \Illuminate\Database\Eloquent\Model
            ? ($record->getAttributes()[$name] ?? null)
            : ($record->$name ?? null);
        if (is_scalar($current) && (string) $current === $value) {
            return;
        }
        // Conferido na leitura do formulário, nesta mesma requisição.
        if (($this->_verifiedNow[$name] ?? null) === $value) {
            $this->_passedNow[$name] = true;

            return;
        }

        if ($this->_outsideSingle($name, $source, $value)) {
            ReferenceGuard::logRefused(sprintf('o campo "%s"', $name));

            throw new ReferenceViolation([$name => self::_optionInvalid()], [$name]);
        }
        // Passou: a mensagem que um Salvar recusado deixou no campo sai da tela.
        $this->_passedNow[$name] = true;
    }

    /** O valor `$value` está fora da lista que o campo de um valor `$name` mostraria? */
    private function _outsideSingle(string $name, array $source, string $value): bool
    {
        // Opção que a resposta de uma ação mandou ao navegador (reloadCombo(),
        // reloadRadio(), addComboOption()): veio do servidor, vale.
        $sent = $this->_known[self::DECLARED]['qr'][$name] ?? null;
        if (is_array($sent) && ReferenceGuard::outsideOffered(array_values((array) ($sent['o'] ?? [])), array_values((array) ($sent['oh'] ?? [])), [$value]) === []) {
            return false;
        }
        // Lista posta pelo código da tela (`setItems()`): é ela que o campo de
        // banco mostra. A lista fixa da tag (`:items` de um select) volta no
        // próximo redesenho, e vale junto.
        if (isset($this->items[$name]) && is_array($this->items[$name])) {
            $keys = array_map('strval', array_keys(\Mad\Support\MadItems::normalize($this->items[$name])));
            if (in_array($value, $keys, true)) {
                return false;
            }
            if (!isset($source['o']) && !isset($source['oh'])) {
                return true;
            }
        }
        if (!isset($source['m'])) {
            return self::_outsideOptions($source, [$value]) !== [] || self::_treeParentRefused($source, $value, null);
        }

        $filters = is_array($source['f'] ?? null) ? $source['f'] : [];
        $parent  = (string) ($source['dp'] ?? '');
        $above   = $parent !== '' ? ($this->fields[$parent] ?? null) : null;
        $narrow  = null;
        if ($filters !== [] || (is_scalar($above) && !is_bool($above) && (string) $above !== '')) {
            $column = (string) ($source['dc'] ?? $parent);
            $narrow = static function ($query) use ($filters, $above, $column): void {
                if ($filters !== []) {
                    \Mad\Database\QuerySource::applyArrayFilters($query, $filters);
                }
                // Cascata: a lista do filho é a do pai escolhido (o pai é
                // conferido como campo próprio). Pai vazio: o filho não é
                // restringido — a tela não teria lista, mas o valor gravado
                // de antes continua valendo.
                if (is_scalar($above) && !is_bool($above) && (string) $above !== '' && $column !== '') {
                    $query->where($column, '=', (string) $above);
                }
            };
        }

        return ReferenceGuard::outsideSource((string) $source['m'], (string) ($source['k'] ?? 'id'), [$value], $narrow) !== []
            || self::_treeParentRefused($source, $value, $narrow);
    }

    /**
     * Combo em árvore sem `parent-selectable`: `$value` é uma conta pai — tem
     * filho na mesma lista que o campo mostra (`pc`: pela coluna pai; `cc` +
     * `cm`: pelo código, fórum #502)? Com a regra "Pode ser escolhida quando"
     * (`sw`, fórum #502), é ela que decide: a coluna da regra do item tem de
     * passar. O navegador não deixa escolher; isto cobre a requisição
     * alterada (fórum #492). Falha ao consultar recusa, como as outras
     * conferências da fonte.
     *
     * @param array<string,mixed> $source a anotação do campo (com `pc`, `cc`/`cm` ou `sw`)
     */
    private static function _treeParentRefused(array $source, string $value, ?\Closure $narrow): bool
    {
        $pc   = \Mad\Form\TreeOptions::column($source['pc'] ?? '');
        $cc   = $pc === '' ? \Mad\Form\TreeOptions::column($source['cc'] ?? '') : '';
        $mask = $cc !== '' ? \Mad\Form\TreeCodeMask::parse($source['cm'] ?? '') : null;
        $rule = \Mad\Form\TreeOptions::ruleFrom($source['sw'] ?? null);
        if ($pc === '' && $mask === null && $rule === null) {
            return false;
        }
        $key = \Mad\Form\TreeOptions::column((string) ($source['k'] ?? '') ?: 'id') ?: 'id';
        try {
            if (isset($source['m'])) {
                $class = \Mad\Form\ModelOptionsLoader::resolveModelClass((string) $source['m']);
                $query = $class::query();
                if ($narrow !== null) {
                    $narrow($query);
                }
            } elseif (isset($source['qs'])) {
                $connection = (string) ($source['qc'] ?? '');
                $query = \Illuminate\Support\Facades\DB::connection($connection !== '' ? $connection : null)->query()
                    ->fromRaw('(' . (string) $source['qs'] . ') as mad_q', array_values((array) ($source['qb'] ?? [])));
            } else {
                return false;
            }

            if ($rule !== null) {
                // O item tem de estar na lista e passar na regra; o valor da
                // coluna é comparado no PHP, nunca montado no SQL.
                $row = (clone $query)->where($key, '=', $value)->first();
                if ($row === null) {
                    return true;
                }

                return !\Mad\Form\TreeOptions::ruleAllows($rule, $row->{$rule['c']} ?? null);
            }
            if ($mask !== null) {
                $code     = (clone $query)->where($key, '=', $value)->value($cc);
                $code     = is_scalar($code) && !is_bool($code) ? (string) $code : '';
                $patterns = $mask->childPatterns($code);
                if ($patterns === []) {
                    return false;
                }

                return $query->where(static function ($w) use ($cc, $patterns): void {
                    foreach ($patterns as $p) {
                        $w->orWhere($cc, 'like', $p);
                    }
                })->where($cc, '<>', $code)->exists();
            }

            return $query->where($pc, '=', $value)->where($key, '<>', $value)->exists();
        } catch (\Throwable $e) {
            try {
                logger()->warning('[MadForm] a conta pai de um combo em árvore não pôde ser conferida: ' . \Mad\Ui\MadErrorRedactor::describeWithoutValues($e));
            } catch (\Throwable) {
                // sem logger: a recusa vale do mesmo jeito
            }

            return true;
        }
    }

    /**
     * As marcas que vão entrar em `$fieldName` (na coluna, ou como ligação nova
     * de um `mode="table"`) são de itens que a consulta do Model das opções
     * devolve para quem salva? Uma marca recusada recusa o Salvar, com a
     * mensagem no campo.
     *
     * @param list<string> $entering as marcas NOVAS (o que já está gravado não vem aqui)
     *
     * @throws ReferenceViolation
     */
    private function _guardSelectionSource(string $fieldName, array $entering): void
    {
        $source = $this->_known[self::DECLARED]['q'][$fieldName] ?? null;
        if (!is_array($source) || isset($this->_assignedNow[$fieldName])) {
            return;
        }
        if ($entering !== [] && (self::_outsideOptions($source, $entering) !== []
            || $this->_outsideCodeList($fieldName, $source, $entering) !== [])) {
            ReferenceGuard::logRefused(sprintf('uma marca do campo "%s"', $fieldName));

            throw new ReferenceViolation(
                [$fieldName => self::_text('mad.form.selection_invalid', [], 'Um dos itens marcados não pode ser gravado: ele não está na sua lista ou não existe mais.')],
                [$fieldName],
            );
        }
        // Passou: a mensagem que um Salvar recusado deixou no campo sai da tela.
        $this->_passedNow[$fieldName] = true;
    }

    /**
     * Das marcas `$entering`, as que estão fora da lista que o código da tela
     * pôs no campo com `setItems()` — num On Change, no mount/onEdit ou no
     * próprio Salvar (fórum #512).
     *
     * Vale só para a seleção sobre Model que MOSTRA essa lista no lugar da do
     * Model (`cl`: DB Checklist, DB Checkbox Group). A conferência do Model
     * (o item existe e quem salva o enxerga) continua valendo antes desta: o
     * item de outro registro da mesma tabela, que a lista da tela não
     * mostrava, era gravado. Sem `setItems()` para o campo, nada muda.
     *
     * A lista vem do estado cifrado da tela, nunca do navegador.
     *
     * @param  array<string,mixed> $source a anotação do campo (com `m`)
     * @param  list<string>        $entering
     * @return list<string>
     */
    private function _outsideCodeList(string $field, array $source, array $entering): array
    {
        if ($entering === [] || empty($source['cl']) || !isset($source['m'])) {
            return [];
        }
        $keys = $this->_codeListKeys($field, (string) ($source['k'] ?? '') ?: 'id');
        if ($keys === null) {
            return [];
        }
        $shown = array_fill_keys($keys, true);

        return array_values(array_filter(
            array_map('strval', $entering),
            static fn (string $mark): bool => !isset($shown[$mark]),
        ));
    }

    /**
     * As chaves da lista que o código pôs no campo `$field` com `setItems()`,
     * como o campo as desenha; null = o código não pôs lista nesse campo.
     *
     * Registro (o checklist recebe as linhas inteiras): a coluna-chave do
     * campo (`key`). Mapa `[valor => rótulo]` ou lista de `{value, label}`:
     * o valor, como no MadItems.
     *
     * @return list<string>|null
     */
    private function _codeListKeys(string $field, string $key): ?array
    {
        $items = $this->items[$field] ?? null;
        if (!is_array($items)) {
            return null;
        }

        $keys = [];
        if ($items !== [] && array_is_list($items)) {
            $records = true;
            foreach ($items as $item) {
                $value = is_array($item) ? ($item[$key] ?? null) : (is_object($item) ? ($item->$key ?? null) : null);
                if (!is_scalar($value) || is_bool($value)) {
                    $records = false;
                    break;
                }
                $keys[] = (string) $value;
            }
            if ($records) {
                return $keys;
            }
        }

        return array_map('strval', array_keys(\Mad\Support\MadItems::normalize($items)));
    }

    /**
     * Das marcas `$entering`, as que a fonte anotada não oferece.
     *
     * @param  array<string,mixed> $source a anotação do campo (`$_known[DECLARED]['q']`)
     * @param  list<string>        $entering
     * @return list<string>
     */
    private static function _outsideOptions(array $source, array $entering): array
    {
        if (isset($source['m'])) {
            return ReferenceGuard::outsideSource((string) $source['m'], (string) ($source['k'] ?? 'id'), $entering);
        }
        if (isset($source['qs'])) {
            return ReferenceGuard::outsideQuery((string) ($source['qc'] ?? ''), (string) $source['qs'], array_values((array) ($source['qb'] ?? [])), (string) ($source['k'] ?? 'id'), $entering);
        }
        if (isset($source['o']) || isset($source['oh'])) {
            return ReferenceGuard::outsideOffered(array_values((array) ($source['o'] ?? [])), array_values((array) ($source['oh'] ?? [])), $entering);
        }

        return [];
    }

    /**
     * Anota o que um campo gravado na própria coluna passa a "ter" depois deste
     * Salvar. Só vira base quando o registro for gravado (_applyBaseUpdates).
     *
     * @param array<int|string,string> $keys    chave => valor da base (ver $_known)
     * @param list<int|string>         $pending chaves criadas agora (não confirmadas até o commit)
     */
    private function _baseUpdate(string $name, array $keys, array $pending = [], bool $file = false): void
    {
        $this->_baseUpdates[$name] = ['k' => $keys, 'u' => array_values($pending), 'file' => $file];
    }

    /**
     * Passa para `$_known` o que os campos gravados na própria coluna têm
     * depois de o registro ser gravado.
     *
     * `$saved` (o `save()` acabou de gravar o registro): a base acompanha a
     * transação — volta ao que era se ela for desfeita, e as chaves criadas
     * agora só são confirmadas quando a transação mais externa confirmar
     * (_remember).
     *
     * Sem `$saved` (o `fillRecord()` foi chamado direto e o código da tela
     * grava o registro depois): não há como saber daqui se a gravação deu
     * certo. Só o registro que já existe ganha base, e o que foi criado agora
     * fica como NÃO confirmado para sempre — nunca vira "outra pessoa removeu"
     * num Salvar seguinte.
     */
    private function _applyBaseUpdates(object $record, bool $saved): void
    {
        $updates            = $this->_baseUpdates;
        $this->_baseUpdates = [];
        if (!$updates) {
            return;
        }

        $parentId = $saved
            ? (($record instanceof \Illuminate\Database\Eloquent\Model) ? $record->getKey() : null)
            : self::_existingKey($record);
        if ($parentId === null || $parentId === '') {
            return;
        }

        foreach ($updates as $name => $update) {
            $name = (string) $name;
            // Campo de arquivo: `v` é o valor que o formulário guarda para o
            // campo — o mesmo de quando a tela foi desenhada, porque o Salvar
            // não mexe nele (ver _fileValueUntouched).
            $seen = null;
            if ($update['file']) {
                $seen = $this->_knownFor($name, $parentId) !== null && is_string($this->_known[$name]['v'] ?? null)
                    ? $this->_known[$name]['v']
                    : (is_scalar($this->fields[$name] ?? null) ? (string) $this->fields[$name] : '');
            }

            if ($saved) {
                $this->_remember($name, $parentId, $update['k'], $record, $update['u']);
                if (!empty($update['saved'])) {
                    $this->_announceSavedFiles($name, [$update['saved']], $record);
                }
            } else {
                if ($update['file'] && !$update['k']) {
                    continue;   // remoção sem confirmação: a base fica como estava
                }
                $this->_known[$name] = ['p' => (string) $parentId, 'k' => $update['k']];
                if ($update['k']) {
                    $this->_known[$name]['u'] = array_fill_keys(array_keys($update['k']), 1);
                }
            }
            if ($seen !== null && isset($this->_known[$name])) {
                $this->_known[$name]['v'] = $seen;
            }
        }
    }

    /**
     * O valor que o formulário guarda para um campo de arquivo único é o que a
     * tela recebeu quando foi desenhada (ninguém — nem o código da tela — mexeu
     * nele)? Esse valor não diz nada sobre o que está na coluna agora: não é
     * gravado.
     */
    private function _fileValueUntouched(object $record, string $fieldName, mixed $value): bool
    {
        $parentId = self::_existingKey($record);
        if ($parentId === null || $this->_knownFor($fieldName, $parentId) === null) {
            return false;
        }
        $seen = $this->_known[$fieldName]['v'] ?? null;

        return is_string($seen) && ($value === null || is_scalar($value)) && (string) $value === $seen;
    }

    /**
     * O arquivo que esta tela tem num campo de arquivo único (`$name`) do
     * registro `$parentId`: ['path' => caminho ('' = a tela não mostra arquivo),
     * 'hash' => impressão digital quando foi ESTA tela que o gravou].
     *
     * Null quando não há base — ou quando ela veio de um Salvar cuja transação
     * não confirmou: aí vale o comportamento de quem não tem base.
     *
     * @return array{path: string, hash: string}|null
     */
    private function _fileBase(string $name, mixed $parentId): ?array
    {
        $known = $parentId !== null ? $this->_knownFor($name, $parentId) : null;
        if ($known === null || !empty($this->_known[$name]['u'])) {
            return null;
        }
        $path = (string) (array_key_first($known) ?? '');

        return ['path' => $path, 'hash' => $path !== '' ? (string) $known[$path] : ''];
    }

    /** Impressão digital do conteúdo de um arquivo enviado ('' se não der para ler). */
    private static function _fileHash(string $tmpPath): string
    {
        return ($tmpPath !== '' && is_file($tmpPath)) ? (string) @sha1_file($tmpPath) : '';
    }

    /**
     * Campo em branco (`''` ou só espaços) → NULL nas colunas que ACEITAM NULL.
     *
     * O POST do MadWire não passa pelo ConvertEmptyStringsToNull do Laravel:
     * um `<mad-input-field>` vazio chegava ao INSERT como `''`. Numa coluna
     * única opcional (CPF, e-mail, código) o segundo registro sem o valor
     * estourava o índice — `1062 Duplicate entry '' for key
     * 'clientes_cpf_unique'` —, e a rule `unique` não avisa antes porque o
     * validator pula regra não implícita em valor vazio. Vazio não é
     * duplicado: o índice único aceita vários NULL.
     *
     * Quem decide é a coluna, não o tipo do campo:
     *   - aceita NULL → NULL;
     *   - NOT NULL    → `''`, como sempre (NULL lá quebraria o INSERT de uma
     *     coluna de texto sem `required` que hoje funciona);
     *   - campo que declara `empty-as` (numérico, escolha) já foi resolvido
     *     no getData() — `empty-as="empty"` continua gravando `''`.
     * Schema indisponível (driver, permissão) → nada muda.
     *
     * @param  array<string,mixed>                $values
     * @param  array<string,array<string,mixed>>  $schema
     * @return array<string,mixed>
     */
    private function _emptyToNull(\Illuminate\Database\Eloquent\Model $record, array $values, array $schema): array
    {
        $empty = [];
        foreach ($values as $key => $value) {
            if (is_string($value) && trim($value) === ''
                && !array_key_exists('emptyAs', $schema[$key] ?? [])) {
                $empty[] = $key;
            }
        }
        if ($empty === []) {
            return $values;
        }

        $nullable = $this->_nullableColumns($record);
        foreach ($empty as $key) {
            if (isset($nullable[strtolower((string) $key)])) {
                $values[$key] = null;
            }
        }

        return $values;
    }

    /**
     * Colunas da tabela do record que aceitam NULL (chave em minúsculas).
     *
     * @return array<string,true>
     */
    private function _nullableColumns(\Illuminate\Database\Eloquent\Model $record): array
    {
        $nullable = [];
        foreach ($this->_columnInfo($record) as $name => $info) {
            if ($info['nullable']) {
                $nullable[$name] = true;
            }
        }

        return $nullable;
    }

    /**
     * Colunas da tabela do record (chave em minúsculas): aceita NULL? é numérica?
     * Cache por instância — um save por request; estático ficaria velho no
     * Octane depois de uma migration. Sem schema (driver, permissão) → `[]`.
     *
     * @return array<string, array{nullable:bool, numeric:bool}>
     */
    private function _columnInfo(\Illuminate\Database\Eloquent\Model $record): array
    {
        $connection = $record->getConnection();
        $key = $connection->getName() . '|' . $record->getTable();

        if (!isset($this->_columnInfoCache[$key])) {
            $info = [];
            try {
                foreach ($connection->getSchemaBuilder()->getColumns($record->getTable()) as $column) {
                    $type = strtolower((string) ($column['type_name'] ?? $column['type'] ?? ''));
                    $info[strtolower((string) $column['name'])] = [
                        'nullable' => !empty($column['nullable']),
                        'numeric'  => (bool) preg_match(
                            '/^(tinyint|smallint|mediumint|int|integer|bigint|int2|int4|int8|serial|bigserial|decimal|numeric|real|double|float|float4|float8|money|smallmoney|number)\b/',
                            $type
                        ),
                    ];
                }
            } catch (\Throwable) {
                // sem schema: segue gravando o que veio (comportamento anterior)
            }
            $this->_columnInfoCache[$key] = $info;
        }

        return $this->_columnInfoCache[$key];
    }

    /** Campos numéricos: o vazio deles vira NULL — ou 0 na coluna numérica NOT NULL. */
    private const NUMERIC_FIELD_TYPES = ['number', 'numeric', 'money', 'spinner', 'range'];

    /**
     * Campo numérico em branco numa coluna numérica NOT NULL → 0.
     *
     * O vazio de um campo numérico vira NULL (ou o que o `empty-as` pedir). Na
     * coluna que não aceita NULL isso derrubava o INSERT — e o `<mad-money-field>`
     * e o `<mad-numeric-field>`, que até a 5.140.1 nunca chegavam vazios (o campo
     * abria e voltava a 0), gravavam 0 nessas colunas sem ninguém pedir. Os apps
     * que dependem disso continuam gravando 0; coluna que aceita NULL recebe NULL.
     *
     * Só NULL é tocado: `empty-as="zero"` já é 0 e `empty-as="empty"` é `''` de
     * propósito. Coluna de texto NOT NULL fica como estava (o 0 seria invenção
     * nossa) e schema indisponível não muda nada.
     *
     * @param  array<string,mixed>                $values
     * @param  array<string,array<string,mixed>>  $schema
     * @return array<string,mixed>
     */
    private function _numericEmptyNotNull(\Illuminate\Database\Eloquent\Model $record, array $values, array $schema): array
    {
        $empty = [];
        foreach ($values as $key => $value) {
            if ($value === null && in_array($schema[$key]['type'] ?? '', self::NUMERIC_FIELD_TYPES, true)) {
                $empty[] = $key;
            }
        }
        if ($empty === []) {
            return $values;
        }

        $columns = $this->_columnInfo($record);
        foreach ($empty as $key) {
            $col = $columns[strtolower((string) $key)] ?? null;
            if ($col !== null && !$col['nullable'] && $col['numeric']) {
                $values[$key] = 0;
            }
        }

        return $values;
    }

    /**
     * Processa campos de arquivo registrados com storage no schema.
     * Chamado automaticamente por fillRecord().
     *
     * Quando um <mad-file-field> declara storage="disk", folder="..." e name-column="...",
     * este método salva o arquivo no disco e seta as colunas no record automaticamente.
     * Se nenhum arquivo novo foi enviado, o valor existente no record é mantido.
     */
    /**
     * Extensoes proibidas em uploads (executaveis server-side, configs Apache, etc).
     * Bloqueio defensivo — ainda que o webserver normalmente nao deva executar
     * PHP no folder de uploads, este e o backup que sobrevive a misconfig.
     */
    private const FORBIDDEN_UPLOAD_EXTENSIONS = MadUploadRules::BLOCKED_EXTENSIONS;

    /**
     * Normaliza folder de upload: rejeita path absoluto e parent traversal (..).
     * Fonte única das regras: MadUploadPath (compartilhada com os blades, que
     * validam no render — ver MadUploadPath::assertValidFolder).
     */
    private function _normalizeUploadFolder(string $folder): string
    {
        return MadUploadPath::normalize($folder);
    }

    /**
     * Colunas de METADADO do upload no `mode="table"`, por convenção. Chave =
     * papel do dado; valores = nomes de coluna aceitos (o primeiro que existir
     * na tabela filha vence). Só preenche coluna que EXISTE e que ainda não
     * recebeu valor — nunca sobrescreve o que o dev mapeou/setou.
     */
    private const UPLOAD_META_COLUMNS = [
        'original' => ['original_name', 'nome_original', 'name_original'],
        'size'     => ['size', 'file_size', 'tamanho', 'bytes'],
        'mime'     => ['mime_type', 'mimetype', 'content_type', 'tipo_mime'],
        'disk'     => ['disk', 'storage_disk'],
    ];

    /** Prop explícita (kebab → camel no parse de props) por papel. */
    private const UPLOAD_META_PROPS = [
        'original' => 'originalNameColumn',
        'size'     => 'sizeColumn',
        'mime'     => 'mimeColumn',
        'disk'     => 'diskColumn',
    ];

    /**
     * Preenche metadados do arquivo no registro filho (mode="table").
     * Regra ÚNICA em {@see \Mad\Service\MadUploadIngest::fillMeta} — o
     * `<mad-db-blocks>` grava item-a-item sem passar por aqui e precisa do
     * mesmo comportamento.
     *
     * @param array{original:string,size:int,mime:string,tmp:string} $meta
     */
    private function _fillUploadMeta(object $child, array $props, array $meta): void
    {
        \Mad\Service\MadUploadIngest::fillMeta($child, [
            'original' => $meta['original'],
            'size'     => $meta['size'] > 0
                ? $meta['size']
                : (is_file($meta['tmp']) ? (int) filesize($meta['tmp']) : 0),
            'mime'     => $meta['mime'] !== ''
                ? $meta['mime']
                : (is_file($meta['tmp']) && function_exists('mime_content_type')
                    ? (string) @mime_content_type($meta['tmp'])
                    : ''),
            'disk'     => \Mad\Service\MadUploadStorage::diskName(),
        ], $props);
    }

    /**
     * Sanitiza nome de arquivo do usuario:
     *   - remove null bytes, separators (/ \), parent traversal
     *   - trim espacos
     *   - rejeita extensoes proibidas (server-side, ainda que client tenha "permitido")
     *   - rejeita "double extensions" do tipo evil.php.jpg (Apache mod_mime fallback)
     */
    private function _sanitizeUploadName(string $name): string
    {
        // Strip path components agressivamente (basename + filtros)
        $clean = basename(str_replace(['\\', "\0"], ['/', ''], $name));
        $clean = trim($clean);
        if ($clean === '' || $clean === '.' || $clean === '..') {
            $clean = 'file';
        }

        $lower = strtolower($clean);

        // Rejeita extensao final proibida
        $ext = strtolower((string) pathinfo($clean, PATHINFO_EXTENSION));
        if ($ext !== '' && in_array($ext, self::FORBIDDEN_UPLOAD_EXTENSIONS, true)) {
            throw new \RuntimeException(__('form.upload_ext_denied', ['ext' => $ext]));
        }

        // Rejeita "double extension" anywhere no nome (ex: evil.php.jpg)
        $forbiddenPattern = '/\.(?:' . implode('|', self::FORBIDDEN_UPLOAD_EXTENSIONS) . ')(?:\.|$)/i';
        if (preg_match($forbiddenPattern, $lower)) {
            throw new \RuntimeException(__('form.upload_ext_token'));
        }

        // Tira caracteres exoticos — mantem letras/digitos/.-_ e espaco; substitui resto por _
        $clean = preg_replace('/[^A-Za-z0-9._\- ]/u', '_', $clean);

        return $clean ?: 'file';
    }

    /**
     * Caminho gravado no banco para um arquivo novo do campo: `<pasta>/<nome>`
     * ou, com `public` (#244), `_public/<pasta>/<hmac>/<nome>` — o endereço
     * sem login de {@see \Mad\Service\MadPublicUpload}.
     */
    private function _uploadKey(string $folder, string $fileName, array $props): string
    {
        if (!empty($props['public'])) {
            return \Mad\Service\MadPublicUpload::path($folder, $fileName);
        }

        return rtrim($folder, '/') . '/' . $fileName;
    }

    private function _buildFileName(string $originalName, string $mode, ?object $record = null): string
    {
        $clean = $this->_sanitizeUploadName($originalName);
        $ext   = pathinfo($clean, PATHINFO_EXTENSION);
        $pk    = $record ? ($record->{$record->getKeyName()} ?? null) : null;

        // Prefixos randomicos com 16 bytes hex (128 bits) — evita colisao de uniqid()
        // e remove dependencia do PID/microtime.
        $rand = bin2hex(random_bytes(8));

        return match ($mode) {
            'unique'   => $rand . ($ext ? ".{$ext}" : ''),
            'original' => $clean,
            'record'   => ($pk ?? $rand) . '_' . $clean,
            default    => $rand . '_' . $clean,
        };
    }

    // Persistência/remoção de arquivo de upload: centralizada em
    // Mad\Service\MadUploadStorage (put/delete), sempre via API de Filesystem
    // do Laravel — disco local default 'mad_uploads' (raiz do projeto) ou o
    // disco de MAD_UPLOAD_DISK (S3 etc). Paths RELATIVOS continuam no banco.

    // ── O disco acompanha a transação do Salvar ──────────────────────────────
    //
    // O disco não tem rollback. Apagar o arquivo NA HORA em que a linha dele é
    // removida deixava, num Salvar que falha depois, a linha de volta no banco
    // (a transação desfaz) apontando para um arquivo que não existe mais.

    /**
     * A conexão do registro `$owner`, quando ELA tem uma transação aberta — ou
     * null (sem transação nessa conexão, o que foi gravado nela está gravado).
     */
    private function _transactingConnection(?object $owner): ?object
    {
        try {
            $connection = ($owner !== null && method_exists($owner, 'getConnection')) ? $owner->getConnection() : null;
            if ($connection !== null && method_exists($connection, 'transactionLevel') && $connection->transactionLevel() > 0) {
                return $connection;
            }
        } catch (\Throwable $e) {
            // sem conexão resolvível: tratado como "sem transação"
        }

        return null;
    }

    /**
     * Roda `$callback` quando a transação em curso CONFIRMAR — na hora, se não
     * há transação aberta (o que foi gravado está gravado). Transação desfeita:
     * não roda.
     *
     * `$owner` é o registro cuja gravação está em jogo (a conexão dele).
     */
    private function _afterCommit(?object $owner, callable $callback): void
    {
        $connection = $this->_transactingConnection($owner);
        if ($connection === null || !method_exists($connection, 'afterCommit')) {
            $callback();

            return;
        }

        $ran  = false;
        $once = static function () use (&$ran, $callback): void {
            if (!$ran) {
                $ran = true;
                $callback();
            }
        };
        try {
            $connection->afterCommit($once);
        } catch (\RuntimeException $e) {
            if ($ran) {
                throw $e;   // a exceção é do próprio callback, não da conexão
            }
            // Sem gerenciador de transações: o que foi gravado está gravado.
            $once();
        }
    }

    /**
     * Tira do disco o arquivo que este Salvar removeu ou trocou — só quando a
     * transação confirmar, e só se nenhuma linha da tabela ainda o cita
     * ({@see \Mad\Database\MadRecordFiles::release()}). Se ela for desfeita, a
     * linha volta e o arquivo continua lá.
     *
     * Os arquivos do mesmo Salvar são conferidos juntos. Sem transação, a
     * conferência espera o fim do save(): antes dele a linha ainda cita o
     * arquivo trocado.
     *
     * Não apaga o caminho que este mesmo Salvar gravou de novo (ver
     * $_filesStored).
     *
     * @param string $column coluna de `$owner` que guardava o caminho
     */
    private function _discardFile(string $path, ?object $owner = null, string $column = ''): void
    {
        if ($path === '' || $owner === null) {
            return;
        }

        $entry = [$owner, $column, $path, \Mad\Database\MadRecordFiles::databaseId($owner)];
        // Uma leva por transação aberta: o savepoint desfeito leva só a dele.
        $transaction = $this->_transactingConnection($owner) !== null ? self::_currentTransaction() : null;
        if ($transaction === null && $this->_storing) {
            $this->_discards[] = $entry;

            return;
        }

        self::$_discardBatches ??= new \WeakMap();
        $moment = $transaction ?? $this;
        self::$_discardBatches[$moment] ??= new \WeakMap();
        if (isset(self::$_discardBatches[$moment][$this])) {
            self::$_discardBatches[$moment][$this]->append($entry);

            return;
        }
        $batch = new \ArrayObject([$entry]);
        self::$_discardBatches[$moment][$this] = $batch;
        if ($transaction !== null) {
            $this->_afterCommit($owner, fn () => $this->_releaseFiles($batch->getArrayCopy()));

            return;
        }
        // Registro preenchido e gravado pelo código da tela, sem o save().
        \Mad\Database\MadRecordFiles::atRequestEnd(function () use ($batch): void {
            unset(self::$_discardBatches[$this]);
            $this->_releaseFiles($batch->getArrayCopy());
        });
    }

    /** A transação em que um afterCommit() seria registrado agora (null = nenhuma: rodaria na hora). */
    private static function _currentTransaction(): ?object
    {
        try {
            return app('db.transactions')->callbackApplicableTransactions()->last();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Confere e apaga uma leva de arquivos, numa consulta por tabela.
     *
     * @param list<array{0: object, 1: string, 2: string, 3: string}> $discards [linha, coluna, caminho, banco]
     */
    private function _releaseFiles(array $discards): void
    {
        $tables = [];
        foreach ($discards as [$owner, $column, $path, $database]) {
            if (isset($this->_filesStored[$path])) {
                continue;
            }
            $key = $owner instanceof \Illuminate\Database\Eloquent\Model
                ? $owner::class . '|' . $owner->getConnectionName() . '|' . $owner->getTable() . '|' . $database
                : spl_object_id($owner);
            $tables[$key] ??= [$owner, [], $database];
            $tables[$key][1][$column][] = $path;
        }
        foreach ($tables as [$owner, $pathsByColumn, $database]) {
            \Mad\Database\MadRecordFiles::release($owner, $pathsByColumn, $database, $this->_diskColumnsOf($owner));
        }
    }

    /**
     * Anota as colunas dos campos de arquivo em disco: as do formulário, que são
     * do registro que ele grava, e as da tabela que cada campo indica.
     *
     * @param array<string,mixed> $fields nome => props do campo, ou coluna => definição da coluna de uma lista
     */
    private function _noteDiskColumns(object $row, array $fields, bool $list = false): void
    {
        if (!$row instanceof \Illuminate\Database\Eloquent\Model) {
            return;
        }
        foreach ($fields as $name => $props) {
            if (!$list && (!is_array($props) || !in_array($props['type'] ?? '', ['file', 'image', 'multi-file'], true))) {
                continue;
            }
            $props = (array) $props;   // a lista dentro da linha diz só 'f' ou 'm'
            if (($props['storage'] ?? ($list ? 'disk' : '')) !== 'disk') {
                continue;
            }
            if (($props['mode'] ?? '') !== 'table' && ($props['kind'] ?? '') !== 'grandchild') {
                $this->_diskColumns[$row->getTable()][(string) $name] = true;
                continue;
            }
            try {
                $model = \Mad\Form\ModelOptionsLoader::resolveModelClass((string) ($props['model'] ?? ''));
                $this->_diskColumns[(new $model())->getTable()][(string) ($props['pathColumn'] ?? '')] = true;
            } catch (\Throwable) {
                // Model que não abre: o campo também não grava.
            }
        }
    }

    /** @return list<string> as colunas anotadas para a tabela de `$row` */
    private function _diskColumnsOf(object $row): array
    {
        return $row instanceof \Illuminate\Database\Eloquent\Model
            ? array_map('strval', array_keys($this->_diskColumns[$row->getTable()] ?? []))
            : [];
    }

    /**
     * Otimiza a imagem de um upload ANTES de ela ir para o disco (fórum #269):
     * `image-max-dimension` e `image-quality` do campo. Sem elas, ou com um
     * arquivo que não é imagem otimizável (GIF, SVG, animada, PDF…), devolve o
     * próprio temporário. Quem recebe tem de chamar {@see _releaseUpload()}.
     *
     * @param array<string,mixed> $props props do campo
     * @return array{path:string,size:int,temp:bool} `size` = bytes de `path`; `temp` = o arquivo é um temporário novo
     */
    private function _optimizedUpload(string $tmpPath, array $props): array
    {
        $unchanged = ['path' => $tmpPath, 'size' => is_file($tmpPath) ? (int) filesize($tmpPath) : 0, 'temp' => false];
        $opts = \Mad\Service\MadImageOptimizer::options($props);
        if ($opts === null) {
            return $unchanged;
        }
        $r = \Mad\Service\MadImageOptimizer::optimize($tmpPath, $opts);

        return $r['changed'] ? ['path' => $r['path'], 'size' => $r['size'], 'temp' => true] : $unchanged;
    }

    /** Apaga o temporário que {@see _optimizedUpload()} criou (o upload original o PHP apaga). */
    private function _releaseUpload(array $upload): void
    {
        if (!empty($upload['temp']) && is_file($upload['path'])) {
            @unlink($upload['path']);
        }
    }

    /**
     * Grava um arquivo enviado e devolve o caminho em que ele ficou (null = não
     * gravou): é esse que vai para o banco, e não o montado pelo nome.
     *
     * Com nome fixo (`file-name` `original` ou `record`), o caminho do nome é
     * usado quando está livre ou quando o arquivo que está nele é o que este
     * Salvar troca. Nos outros casos o arquivo entra com outro nome — também
     * quando alguém cita o caminho e o arquivo não está no disco.
     *
     * @param array<string,mixed> $props   props do campo
     * @param ?object             $named   registro que dá o nome no modo `record`
     * @param ?object             $owner   linha que guarda o caminho em `$column`
     * @param list<string>        $kept    caminhos que continuam no campo: não são trocados
     * @param array<string,mixed> $dropped caminhos de linhas de `$owner` que este Salvar excluiu
     */
    private function _storeUpload(string $tmpPath, string $originalName, array $props, ?object $named, ?object $owner, string $column, array $kept = [], array $dropped = []): ?string
    {
        $mode   = (string) ($props['fileName'] ?? 'prefix');
        $folder = $this->_normalizeUploadFolder((string) ($props['folder'] ?? 'uploads'));
        $name   = $this->_buildFileName($originalName, $mode, $named);
        $path   = $this->_uploadKey($folder, $name, $props);
        if (self::_uniqueFileNames($mode)) {
            return $this->_storeFile($tmpPath, $path, $owner) ? $path : null;
        }

        $holder = in_array($path, $kept, true)
            ? 'other'
            : \Mad\Database\MadRecordFiles::holder($owner, $column, $path, $owner !== null ? $this->_diskColumnsOf($owner) : []);
        if ($holder !== 'other') {
            if (MadUploadStorage::putNew($tmpPath, $path)) {
                $this->_noteStored($path, $path, $owner);

                return $path;
            }
            if ($holder === 'own' || isset($dropped[$path])) {
                return $this->_storeFile($tmpPath, $path, $owner, true) ? $path : null;
            }
        }
        // Outro nome antes do _uploadKey: a pasta do arquivo público sai dele.
        $path = $this->_uploadKey($folder, MadUploadStorage::otherName($name), $props);

        return $this->_storeFile($tmpPath, $path, $owner) ? $path : null;
    }

    /**
     * Grava no disco um arquivo enviado, acompanhando a transação do Salvar:
     *
     *  - caminho novo: o arquivo de um Salvar desfeito sai do disco junto com a
     *    transação — a linha dele nunca existiu;
     *  - `$replace`, no lugar do arquivo que a linha já tinha: o conteúdo novo
     *    espera num caminho provisório e só ocupa o lugar do antigo quando a
     *    transação confirma. Gravar por cima na hora perdia o arquivo antigo
     *    num Salvar que falha depois.
     *
     * Sem transação aberta o arquivo é gravado na hora, como sempre.
     */
    private function _storeFile(string $tmpPath, string $path, ?object $owner = null, bool $replace = false): bool
    {
        $waits = $replace && $this->_transactingConnection($owner) !== null;
        if ($waits) {
            try {
                $waits = MadUploadStorage::exists($path);
            } catch (\Throwable) {
                // Não deu para saber: espera, como se existisse.
            }
        }
        $target = $waits ? $path . '.' . bin2hex(random_bytes(6)) . '.tmp' : $path;

        if (!MadUploadStorage::put($tmpPath, $target)) {
            return false;
        }
        $this->_noteStored($path, $target, $owner);

        return true;
    }

    /**
     * O arquivo de `$path` foi gravado em `$target` (o próprio caminho, ou um
     * provisório): ocupa o lugar quando a transação confirma, e sai do disco se
     * ela for desfeita.
     */
    private function _noteStored(string $path, string $target, ?object $owner): void
    {
        $this->_filesStored[$path] = true;
        $connection = $this->_transactingConnection($owner);
        if ($connection === null) {
            return;   // sem transação não há o que desfazer nem o que esperar
        }

        if ($target !== $path) {
            $this->_afterCommit($owner, static function () use ($target, $path): void {
                try {
                    MadUploadStorage::replace($target, $path);
                } catch (\Throwable $e) {
                    error_log('[MadForm] o arquivo novo de "' . $path . '" ficou em "' . $target . '": ' . $e->getMessage());
                }
            });
        }

        try {
            if (method_exists($connection, 'afterRollBack')) {
                $connection->afterRollBack(function () use ($path, $target): void {
                    unset($this->_filesStored[$path]);
                    try {
                        MadUploadStorage::delete($target);
                    } catch (\Throwable $e) {
                        error_log('[MadForm] o arquivo "' . $target . '" de um Salvar desfeito não saiu do disco: ' . $e->getMessage());
                    }
                });
            }
        } catch (\Throwable $e) {
            // Sem gerenciador de transações: o arquivo fica, como sempre ficou.
        }
    }

    /** O `file-name` do campo sorteia o nome do arquivo (nunca repete um caminho)? */
    private static function _uniqueFileNames(mixed $mode): bool
    {
        return !in_array((string) $mode, ['original', 'record'], true);
    }

    // ── Arquivo novo que acabou de ser gravado: o campo fica sabendo ─────────
    //
    // A tela não é redesenhada depois do Salvar. O campo de upload continuava
    // com o arquivo como "novo" e o mandava de novo a cada Salvar: o servidor
    // apagava a linha (e o arquivo) do envio anterior e gravava outra, com
    // outra chave — quem apontava para a chave antiga ficava órfão.
    //
    // Cada arquivo novo viaja com um identificador que o navegador sorteou
    // (`__mad_new_files[campo][]`, na ordem dos arquivos). A resposta devolve,
    // por identificador, onde o arquivo foi gravado (op `files_saved`), e o
    // campo passa a tratá-lo como um arquivo que já existe.

    /**
     * Identificador de cada arquivo novo de um campo, na ordem do envio. Vazio
     * ('') quando o navegador não mandou (tela aberta antes desta versão) ou
     * quando a lista não casa com os arquivos — sem identificador o campo não
     * é avisado e segue como antes.
     *
     * @return list<string>
     */
    private function _newFileIds(string $field, int $count): array
    {
        $ids = $_POST['__mad_new_files'][$field] ?? [];
        if (is_string($ids)) {
            $ids = [$ids];
        }
        $ids = is_array($ids) ? array_values($ids) : [];
        if ($count <= 0 || count($ids) !== $count) {
            return $count > 0 ? array_fill(0, $count, '') : [];
        }

        return array_map(
            static fn ($id): string => (is_string($id) && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id)) ? $id : '',
            $ids
        );
    }

    /**
     * Enfileira o aviso `files_saved` para o campo `$field` (nome do Upload
     * Múltiplo, ou `lista__linha__coluna` de uma célula Arquivos) — só quando a
     * transação confirmar: de um Salvar desfeito o arquivo não ficou gravado, e
     * o campo tem de mandá-lo de novo na próxima tentativa.
     *
     * @param list<array{uid:string,key:string,name:string,url:string,preview?:string,id?:int|string}> $files
     */
    private function _announceSavedFiles(string $field, array $files, ?object $owner): void
    {
        $files = array_values(array_filter($files, static fn (array $f): bool => ($f['uid'] ?? '') !== ''));
        if ($field === '' || !$files) {
            return;
        }

        $this->_afterCommit($owner, function () use ($field, $files): void {
            $this->_pendingFlOps[] = ['op' => 'files_saved', 'field' => $field, 'files' => $files];
        });
    }

    /** Nome de exibição de um arquivo gravado: sem o prefixo sorteado do `file-name="prefix"`. */
    private static function _storedFileLabel(string $path): string
    {
        $bn = basename($path);

        return preg_match('/^[a-f0-9]{13,16}_(.+)$/i', $bn, $m) ? $m[1] : $bn;
    }

    /**
     * Endereço de download de um arquivo gravado no disco (o mesmo que o Blade do
     * campo emite), com o registro que guarda o caminho como dono (fw#537/#713):
     * a rota confere que quem baixa ainda enxerga esse registro.
     */
    private static function _storedFileUrl(string $path, string $label, ?object $owner = null): string
    {
        return function_exists('mad_download_url') ? (string) mad_download_url($path, $label, $owner) : '';
    }

    /** Endereço para VER o arquivo gravado na tela (prévia de PDF/imagem, fórum #460); '' nos outros tipos. */
    private static function _storedFilePreview(string $path, ?object $owner = null): string
    {
        return function_exists('mad_preview_url') ? (string) mad_preview_url($path, $owner) : '';
    }

    /**
     * Normaliza $_FILES['mad_fl_files'] (uploads por-linha de field-list/detail-form)
     * para [ "detail__rowId__field" => [ ['name','tmp_name','error','size'], ... ] ].
     *
     * O cliente envia cada arquivo como mad_fl_files[<key>][<i>] (ver
     * mad-livewire.js / madFileCell), então o PHP monta a estrutura aninhada
     * padrão de $_FILES por sub-array.
     */
    private function _collectMadFlFiles(): array
    {
        if ($this->_madFlFilesCache !== null) {
            return $this->_madFlFilesCache;
        }
        $out = [];
        $f   = $_FILES['mad_fl_files'] ?? null;
        if (is_array($f) && isset($f['name']) && is_array($f['name'])) {
            foreach ($f['name'] as $key => $names) {
                if (!is_array($names)) {
                    continue;
                }
                // Identificador que o navegador deu a cada arquivo novo da
                // célula, na mesma ordem (ver _newFileIds).
                $ids = $this->_newFileIds((string) $key, count($names));
                $n   = 0;
                foreach (array_keys($names) as $i) {
                    $out[$key][] = [
                        'name'     => $f['name'][$key][$i]     ?? '',
                        'tmp_name' => $f['tmp_name'][$key][$i] ?? '',
                        'error'    => $f['error'][$key][$i]    ?? UPLOAD_ERR_NO_FILE,
                        'size'     => $f['size'][$key][$i]     ?? 0,
                        'uid'      => $ids[$n++] ?? '',
                    ];
                }
            }
        }
        $this->_madFlFilesCache = $out;
        return $out;
    }

    /**
     * Arquivos enviados para uma (detail, linha, coluna) específica.
     * Retorna apenas os uploads OK.
     *
     * @return array<int, array{name:string,tmp_name:string,error:int,size:int,uid:string}>
     */
    private function _madFlFilesFor(string $detailName, string $rowId, string $field): array
    {
        if ($rowId === '') {
            return [];
        }
        $all   = $this->_collectMadFlFiles();
        $files = $all["{$detailName}__{$rowId}__{$field}"] ?? [];
        return array_values(array_filter(
            $files,
            fn ($f) => !empty($f['tmp_name']) && (int) ($f['error'] ?? 1) === UPLOAD_ERR_OK
        ));
    }

    /** Tipos do MadFormRegistry cujo VALOR nao viaja em $_POST. */
    private const UPLOAD_FIELD_TYPES = ['file', 'image', 'multi-file'];

    /**
     * Concilia dados e rules dos campos de UPLOAD antes de validar.
     *
     * O problema: validate() roda sobre $this->fields, que e o POST do
     * formulario — e um `<input type="file">` nao posta valor nenhum, o arquivo
     * vive em $_FILES. Uma coluna NOT NULL com imagem gerava
     * `'foto' => 'required'`, e o usuario via "campo obrigatorio" com o arquivo
     * visivelmente anexado na tela. A gravacao sempre esteve certa
     * (_processFileUploads mantem o valor existente quando nao ha arquivo
     * novo); so a validacao estava cega.
     *
     * Dois ajustes, ambos restritos aos campos de upload declarados no schema:
     *   - `required` passa a olhar $_FILES e o valor ja persistido; remocao
     *     explicita (`__mad_file_removed`) continua reprovando, que e o
     *     comportamento correto;
     *   - rules de TAMANHO de string (max/min/size) saem: com storage no disco
     *     o campo posta uma URL assinada de download, e em base64 posta a data
     *     URI inteira — nenhum dos dois e o que vai pro banco, entao medir o
     *     texto postado reprovava registro intocado.
     *
     * @param array<string,mixed> $fields
     * @param array<string,mixed> $rules
     * @return array{0: array<string,mixed>, 1: array<string,mixed>}
     */
    private function _reconcileUploadRules(array $fields, array $rules): array
    {
        $schema = MadFormRegistry::fromRequest();
        if (empty($schema) || empty($rules)) {
            return [$fields, $rules];
        }

        $removed = $_POST['__mad_file_removed'] ?? [];

        foreach ($schema as $fieldName => $props) {
            if (!isset($rules[$fieldName])) continue;
            if (!in_array($props['type'] ?? '', self::UPLOAD_FIELD_TYPES, true)) continue;

            $rules[$fieldName] = self::_stripLengthRules($rules[$fieldName]);

            if (!empty($removed[$fieldName])) {
                $fields[$fieldName] = '';
                continue;
            }

            $hasNewFile = !empty($_FILES[$fieldName]['tmp_name'])
                && (int) ($_FILES[$fieldName]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;

            if ($hasNewFile && ($fields[$fieldName] ?? '') === '') {
                // Sentinela: o valor real (path ou base64) so existe depois do
                // upload. Aqui basta provar ao `required` que ha arquivo.
                $fields[$fieldName] = (string) $_FILES[$fieldName]['name'];
            }
        }

        return [$fields, $rules];
    }

    /** Remove max/min/size de uma rule (string pipe ou array). */
    private static function _stripLengthRules(mixed $rule): mixed
    {
        $drop = static fn ($r) => !(is_string($r) && preg_match('/^(max|min|size):/i', $r));

        if (is_string($rule)) {
            return implode('|', array_filter(explode('|', $rule), $drop));
        }
        if (is_array($rule)) {
            return array_values(array_filter($rule, $drop));
        }

        return $rule;
    }

    private function _processFileUploads(object $record): void
    {
        $schema  = MadFormRegistry::fromRequest();
        $removed = $_POST['__mad_file_removed'] ?? [];
        $drawn   = MadFormRegistry::requestSchema();
        // O campo que "Visível para" esconde de quem salva não vem com o tipo: conta também.
        $hidden = array_diff_key((array) ($drawn['__mad_visible_for'] ?? []), $drawn);
        $this->_noteDiskColumns($record, $drawn + array_fill_keys(array_keys($hidden), ['type' => 'file', 'storage' => 'disk']));

        if (empty($schema)) {
            // Sem o formulário recebido não há campo de upload a gravar — mas a
            // Imagem guardada na própria coluna entra pelo `fill()`, e os
            // limites dela estão no estado da tela.
            if (!empty($this->_known[self::DECLARED]['i'])) {
                $this->_checkUploads([], $record);
            }

            return;
        }

        // Tamanho, tipo e quantidade que cada campo de upload declara, e o
        // arquivo que o PHP recusou: erro NO CAMPO, antes de gravar qualquer coisa.
        $this->_checkUploads($schema, $record);

        foreach ($schema as $fieldName => $props) {
            $type    = $props['type'] ?? '';
            $storage = $props['storage'] ?? '';

            if (($type !== 'file' && $type !== 'image') || !$storage) {
                continue;
            }
            if (!$this->_writesAsDrawn((string) $fieldName, (array) $props)) {
                continue;
            }

            if ($storage === 'disk') {
                $this->_processDiskFile($record, (string) $fieldName, $props, !empty($removed[$fieldName]));
                continue;
            }

            // storage="db" → o arquivo (e a remoção) são tratados pelo
            // _processBlobUpload no _afterStore (requer prepared statement
            // para gravar/limpar a coluna BLOB). Aqui só o nome.
            if (!empty($removed[$fieldName])) {
                continue;
            }
            if (empty($_FILES[$fieldName]['tmp_name'])
                || $_FILES[$fieldName]['error'] !== UPLOAD_ERR_OK) {
                continue;
            }

            // Sanitiza upfront — tambem aborta upload se extensao proibida
            // (php, htaccess, etc). Armazena o nome sanitizado (NAO o cru do
            // POST — evita XSS quando o nome e renderizado como link de download).
            $cleanName  = $this->_sanitizeUploadName($_FILES[$fieldName]['name']);
            $nameColumn = $props['nameColumn'] ?? '';
            // O mesmo arquivo que esta tela já gravou (reenvio do campo que não
            // foi esvaziado): não é troca — o nome fica o que está no registro
            // (ver _processBlobUpload).
            if ($nameColumn && !$this->_blobResent($record, (string) $fieldName, (string) $_FILES[$fieldName]['tmp_name'])) {
                $record->$nameColumn = $cleanName;
            }
        }
    }

    /**
     * O arquivo enviado para um campo gravado NO BANCO é o mesmo (mesmo
     * conteúdo) que esta tela já gravou nele? O campo não é esvaziado depois do
     * Salvar (JavaScript anterior, `<mad-image-field>`): ele manda o arquivo de
     * novo a cada Salvar, e regravá-lo punha de volta o arquivo antigo por cima
     * do que outra aba (ou outra pessoa) gravou depois (fw#162).
     */
    private function _blobResent(object $record, string $fieldName, string $tmpPath): bool
    {
        $base = $this->_fileBase($fieldName, self::_existingKey($record));
        $hash = self::_fileHash($tmpPath);

        return $base !== null && $base['hash'] !== '' && $hash !== '' && hash_equals($base['hash'], $hash);
    }

    /** Impressão digital do conteúdo guardado AGORA numa coluna BLOB (base64) do registro ('' = vazia). */
    private function _storedBlobHash(object $record, string $column): string
    {
        try {
            $pk   = $record->getKeyName();
            $conn = \Illuminate\Support\Facades\DB::connection($record->getConnectionName());
            $raw  = $conn->table($record->getTable())->where($pk, $record->$pk)->value($column);
        } catch (\Throwable) {
            return '';
        }
        if (is_resource($raw)) {
            $raw = stream_get_contents($raw);
        }
        if (!is_string($raw) || $raw === '') {
            return '';
        }
        $binary = base64_decode($raw, true);

        return sha1($binary === false ? $raw : $binary);
    }

    /**
     * Campo de arquivo ÚNICO gravado no disco (`<mad-file-field>`,
     * `<mad-image-field>`, avatar, assinatura): remoção e troca.
     *
     * O que está em jogo é a coluna como ela está AGORA (o registro lido neste
     * Salvar), não o que a tela mostrava quando abriu:
     *
     *  - o arquivo antigo só sai do disco quando a transação confirma
     *    (_discardFile). Apagá-lo na hora deixava, num Salvar que falha depois,
     *    o registro de volta apontando para um arquivo que não existe mais;
     *  - REMOVER só remove o arquivo que esta tela mostrou. O campo não é
     *    redesenhado depois do Salvar, e a marca de removido segue indo em todo
     *    Salvar: sem isto ela apagava o arquivo que outra aba gravasse depois;
     *  - o arquivo que esta tela JÁ gravou (mesmo conteúdo) não é troca: o
     *    `<input type="file">` também não é esvaziado, e o manda de novo a cada
     *    Salvar — antes ele era regravado com outro nome toda vez, por cima do
     *    que outra aba tivesse posto no lugar.
     *
     * Sem base (tela aberta antes desta versão, tela que não diz qual registro
     * tem aberto): remove e troca o que estiver na coluna, como sempre.
     */
    private function _processDiskFile(object $record, string $fieldName, array $props, bool $removed): void
    {
        $nameColumn = (string) ($props['nameColumn'] ?? '');

        // Sem remoção e sem arquivo novo → mantém valor existente. (Antes de
        // ler a coluna: o campo de arquivo de um editor de detalhe também está
        // no schema, e não é coluna deste registro.)
        $file = $_FILES[$fieldName] ?? null;
        if (!is_array($file) || !is_string($file['tmp_name'] ?? null) || $file['tmp_name'] === ''
            || ($file['error'] ?? null) !== UPLOAD_ERR_OK) {
            $file = null;
        }
        if (!$removed && $file === null) {
            return;
        }

        $current = (string) ($record->$fieldName ?? '');
        $base    = $this->_fileBase($fieldName, self::_existingKey($record));

        // ── Arquivo removido pelo usuário (clicou X no existente) ───────────
        if ($removed) {
            if ($base !== null && $current !== $base['path']) {
                // O que está na coluna não é o que esta tela mostrava: outra
                // aba (ou outra pessoa) já trocou ou removeu o arquivo — ou esta
                // tela nem mostrava arquivo (marca que sobrou de uma remoção
                // anterior). Nada a remover; se havia o que avisar, avisa.
                if ($base['path'] !== '' && $current !== '') {
                    $this->warnChildRowsGone([], [self::_storedFileLabel($base['path'])]);
                }
            } else {
                $this->_discardFile($current, $record, $fieldName);
                $record->$fieldName = null;
                if ($nameColumn !== '') {
                    $record->$nameColumn = null;
                }
            }
            // Daqui em diante esta tela não mostra arquivo. ('' marca a remoção
            // como não confirmada até a transação confirmar.)
            $this->_baseUpdate($fieldName, [], [''], true);

            return;
        }

        // ── Arquivo novo enviado ────────────────────────────────────────────
        // Sanitiza upfront para usar tanto no fs quanto no nameColumn —
        // tambem aborta upload se extensao proibida (php, htaccess, etc).
        $originalName = (string) ($file['name'] ?? '');
        $cleanName    = $this->_sanitizeUploadName($originalName);
        $hash         = self::_fileHash($file['tmp_name']);

        // O mesmo arquivo que esta tela já gravou: não é troca.
        if ($base !== null && $base['hash'] !== '' && $hash !== '' && hash_equals($base['hash'], $hash)) {
            if ($current !== $base['path']) {
                // …e ele não está mais na coluna: outra aba já o trocou ou removeu.
                $this->warnChildRowsGone([], [self::_storedFileLabel($base['path'])]);
            }

            return;
        }

        $upload = $this->_optimizedUpload($file['tmp_name'], $props);
        try {
            $relPath = $this->_storeUpload($upload['path'], $originalName, $props, $record, $record, $fieldName);   // path relativo gravado no banco
        } finally {
            $this->_releaseUpload($upload);
        }
        if ($relPath === null) {
            return;
        }
        // O antigo sai quando a transação confirmar (e não sai se o novo
        // ocupou o mesmo caminho — `file-name="original"` / `"record"`).
        $this->_discardFile($current, $record, $fieldName);

        $record->$fieldName = $relPath;
        if ($nameColumn !== '') {
            // Armazena nome sanitizado (NAO o cru do POST — evita XSS quando
            // o nome e renderizado como link de download).
            $record->$nameColumn = $cleanName;
        }
        $this->_baseUpdate($fieldName, [$relPath => $hash], [$relPath], true);

        // O campo de arquivo fica sabendo que o arquivo foi gravado (op
        // `files_saved`, depois de o registro ser gravado e a transação
        // confirmar): deixa de mandá-lo a cada Salvar, e o Remover passa a
        // valer para ele. Só o `<mad-file-field>` manda identificador.
        $uid = ($props['type'] ?? '') === 'file' ? ($this->_newFileIds($fieldName, 1)[0] ?? '') : '';
        if ($uid !== '') {
            $label = $nameColumn !== '' ? $cleanName : self::_storedFileLabel($relPath);
            $this->_baseUpdates[$fieldName]['saved'] = [
                'uid' => $uid, 'key' => $relPath, 'name' => $label, 'url' => self::_storedFileUrl($relPath, $label, $record),
                'preview' => self::_storedFilePreview($relPath, $record),
            ];
        }
    }

    /**
     * Encapsula o ciclo completo de persistência: fillRecord + store + afterStore.
     *
     * - fillRecord(): preenche campos do form + processa single-file uploads
     * - store(): persiste o record no banco (gera ID se novo)
     * - _afterStore(): processa campos que dependem do ID (multi-file table, etc.)
     *
     * O dev pode setar campos extras ANTES de chamar save() — eles serão
     * preservados desde que não colidam com campos do formulário.
     *
     *   $record->negociacao_id = $this->negociacaoId;
     *   $this->form->save($record);
     *
     * $extra (simétrico ao fill($data, $extra)) aplica valores APÓS o
     * fromArray e ANTES do store — ideal pra coerções de unidade/formato que
     * divergem entre UI e banco (ex: progresso 0..100 → 0..1), normalização
     * de null, ou geração de PK slug. Cada valor pode ser literal ou Closure
     * `fn($currentValue, $record) => $newValue`:
     *
     *   $this->form->save($task, [
     *       'progress'  => max(0, min(1, $pct / 100)),          // literal
     *       'milestone' => fn($v) => !empty($v) && $v !== '0' ? 1 : 0,  // closure
     *       'id'        => $this->generateUniqueId('GanttTask', $data->name),
     *   ]);
     *
     * Alternativamente, $extra pode ser uma Closure ÚNICA `fn($record)` que
     * recebe o record já prepopulado e o muta direto (mais natural pra lógica
     * imperativa / cross-campo):
     *
     *   $this->form->save($task, function ($task) {
     *       $task->progress  = $task->progress > 1 ? $task->progress / 100 : $task->progress;
     *       $task->owner_id  = trim((string) $task->owner_id) ?: null;
     *       if (empty($task->id)) $task->id = $this->generateUniqueId('GanttTask', (string) $task->name);
     *   });
     *
     * @param object         $record Record a persistir
     * @param array|\Closure $extra  Array campo=>valor|Closure (pós-fromArray),
     *                               ou Closure única fn($record) que muta o record
     * @return object O próprio record (para encadeamento)
     */
    public function save(object $record, array|\Closure $extra = []): object
    {
        if ($this->_storing) {
            return $this->_storeRecord($record, $extra);
        }
        // Sem transação, os arquivos trocados e removidos só são conferidos com
        // tudo gravado; se o Salvar falhar no meio, nenhum sai.
        $this->_storing = true;
        try {
            $this->_storeRecord($record, $extra);
            $this->_releaseFiles($this->_discards);
        } finally {
            $this->_storing  = false;
            $this->_discards = [];
        }

        return $record;
    }

    /** O save(), do preenchimento às linhas filhas. */
    private function _storeRecord(object $record, array|\Closure $extra): object
    {
        // Antes de gravar qualquer coisa: a página mostra os anexos deste registro?
        $this->_confirmUploadLists($record);

        // O que os campos gravados na própria coluna passam a "ter" só vale
        // depois de o registro ser gravado (_applyBaseUpdates, mais abaixo).
        $this->_saving      = true;
        $this->_baseUpdates = [];
        try {
            $this->fillRecord($record);
        } finally {
            $this->_saving = false;
        }

        if ($extra instanceof \Closure) {
            // Closure única: recebe o record já prepopulado (pós-fillRecord) e
            // o muta direto, ANTES do store. Não precisa devolver nada — o
            // próprio $record é a saída. Ideal pra coerções de unidade/formato
            // (progress 0..100 → 0..1), null e PK slug, sem montar array.
            //   $this->form->save($task, function ($task) {
            //       $task->progress = $task->progress / 100;
            //       if (empty($task->id)) $task->id = $this->generateUniqueId(...);
            //   });
            $extra($record);
        } else {
            foreach ($extra as $field => $value) {
                $record->$field = $value instanceof \Closure
                    ? $value($record->$field ?? null, $record)
                    : $value;
            }
        }

        $this->_checkOffScreenRequired($record);

        try {
            $record->save();
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            throw $this->_uniqueViolation($e, $record);
        } catch (\Mad\Database\UnitScopeViolation) {
            throw $this->_unitViolation();
        } catch (\Mad\Database\TenantScopeViolation) {
            throw $this->_tenantViolation();
        } catch (\Mad\Database\ReferenceScopeViolation $e) {
            throw $this->_referenceViolation($e);
        } catch (\Illuminate\Database\QueryException $e) {
            $column = self::_notNullColumn($e);
            if ($column === null) {
                throw $e;
            }
            throw $this->_notNullViolation($column, $e);
        }
        $this->_applyBaseUpdates($record, true);
        $this->_afterStore($record);
        if (($savedRef = self::_recordRef($record)) !== null) {
            $home = self::_recordHome($record);
            $this->_known[self::SAVED] = ['p' => $savedRef, 'k' => [], 'b' => $home];
            unset($this->_known[self::DECLARED]['uo']);
            $this->_recordsSaved[self::_recordPrint($home, (string) self::_existingKey($record))] = true;
            $this->_noteRowsSaved($record);
        }
        // Rotinas "ao salvar" do registro: depois das linhas filhas gravadas,
        // dentro da transação do onSave() da página (Mad\Routine).
        \Mad\Routine\RoutineTriggers::afterSave($record);
        return $record;
    }

    /**
     * Chave do registro que este formulário abriu (`fill($registro)`) ou gravou
     * por último (`save()`), lida do estado da tela — nunca do navegador. Null
     * em cadastro novo ainda não salvo.
     */
    /**
     * Registro dono do arquivo `$path` do campo `$field`, para a URL de
     * download assinada com dono (fw#537): o registro que esta requisição
     * abriu com fill(), quando a coluna dele ainda guarda esse caminho. Fora
     * disso (valor posto pelo código, redesenho depois de uma ação), null — o
     * link sai como sempre.
     *
     * @internal usado pelas views dos campos de arquivo
     */
    public function fileOwnerFor(string $field, mixed $path): ?object
    {
        $record = $this->_sourceRecord ?? null;
        if (!$record instanceof \Illuminate\Database\Eloquent\Model || !$record->exists
            || !is_string($path) || $path === '' || $field === '') {
            return null;
        }
        $stored = $record->getAttribute($field);
        if (!is_string($stored) || $stored === '') {
            return null;
        }

        return $stored === $path || in_array($path, array_map('trim', explode(',', $stored)), true) ? $record : null;
    }

    public function loadedRecordKey(): ?string
    {
        foreach ([self::SAVED, self::LOADED] as $name) {
            $ref = (string) ($this->_known[$name]['p'] ?? '');
            $pos = strrpos($ref, '#');
            if ($pos !== false && $pos < strlen($ref) - 1) {
                return substr($ref, $pos + 1);
            }
        }

        return null;
    }

    /** tenant_id de outra empresa (fw#535) → erro no campo `tenant_id` (toast sem o campo). */
    private function _tenantViolation(): MadValidationException
    {
        try {
            $message = mad_t('mad.error.tenant_not_allowed');
        } catch (\Throwable) {
            $message = '';
        }
        if ($message === '' || $message === 'mad.error.tenant_not_allowed') {
            $message = 'O registro não pode ser gravado em outra empresa.';
        }

        return new MadValidationException(
            ['tenant_id' => $message],
            ['tenant_id'],
            '',
            $this->_knownFieldNames($this->fields),
        );
    }

    /**
     * unit_id de uma unidade que não é do usuário (BelongsToUnit) → erro no
     * campo `unit_id`; sem o campo na tela vira erro órfão e o asInline() leva
     * a mensagem pro toast — nunca o diálogo de erro técnico.
     */
    private function _unitViolation(): MadValidationException
    {
        try {
            $message = mad_t('mad.error.unit_not_allowed');
        } catch (\Throwable) {
            $message = '';
        }
        if ($message === '' || $message === 'mad.error.unit_not_allowed') {
            $message = 'Você não tem acesso à unidade escolhida.';
        }

        return new MadValidationException(
            ['unit_id' => $message],
            ['unit_id'],
            '',
            $this->_knownFieldNames($this->fields),
        );
    }

    /**
     * Chave para um registro que quem salva não enxerga (outra empresa, unidade
     * que não é do usuário, registro que não existe — ScopedReferences) → erro
     * no campo da chave. Sem o campo na tela a mensagem diz qual é (o
     * asInline() a leva para o aviso).
     */
    private function _referenceViolation(\Mad\Database\ReferenceScopeViolation $e): MadValidationException
    {
        $known = $this->_knownFieldNames($this->fields);
        $field = $e->column;
        ReferenceGuard::logRefused(sprintf('o campo "%s"', $field));

        return new MadValidationException(
            [$field => in_array($field, $known, true) ? self::_optionInvalid() : $e->getMessage()],
            [$field],
            '',
            $known,
        );
    }

    /** "A opção escolhida não está na sua lista ou não existe mais." — o erro no próprio campo. */
    private static function _optionInvalid(): string
    {
        return self::_text('mad.form.option_invalid', [], 'A opção escolhida não está na sua lista ou não existe mais.');
    }

    /**
     * Valor repetido recusado pelo ÍNDICE ÚNICO do banco → erro no campo, com a
     * mesma mensagem da rule `unique` ("O campo CPF já está sendo utilizado.").
     *
     * Sem isto a exceção subia até o `catch (\Throwable)` do `onSave` e o
     * usuário via o SQL cru num diálogo. Como MadValidationException, o
     * `catch (MadValidationException $e) { return $e->asInline(); }` que todo
     * form já tem pinta o campo — e o `DB::transaction()` em volta desfaz o que
     * veio antes. Coluna que a tela não tem (ou índice não identificado) vira
     * erro órfão: o asInline() leva a mensagem pro toast.
     */
    private function _uniqueViolation(\Illuminate\Database\UniqueConstraintViolationException $e, object $record): MadValidationException
    {
        $known   = $this->_knownFieldNames($this->fields);
        $labels  = $this->_fieldLabels();
        $columns = MadUniqueViolation::columns(
            $e,
            $record instanceof \Illuminate\Database\Eloquent\Model ? $record : null,
        );

        $errors = [];
        foreach ($columns as $column) {
            if (in_array($column, $known, true)) {
                $errors[$column] = MadValidator::ruleMessage('unique', (string) ($labels[$column] ?? $column));
            }
        }

        if ($errors === []) {
            $errors[$columns[0] ?? '__unique'] = self::_duplicateRecordMessage();
        }

        return new MadValidationException($errors, array_keys($errors), '', $known);
    }

    /**
     * Coluna NOT NULL sem DEFAULT que ficou vazia e não tem `required` nas
     * regras: quem recusa é o banco. Sem isto o usuário via o SQLSTATE cru,
     * com o SQL e o caminho do arquivo do banco. Vira a mesma mensagem do
     * `required` ("O campo X é obrigatório."), no campo quando a tela o tem e
     * no toast quando não tem (fw#373).
     */
    private function _notNullViolation(string $column, \Illuminate\Database\QueryException $e): MadValidationException
    {
        $known  = $this->_knownFieldNames($this->fields);
        $labels = $this->_fieldLabels();

        return new MadValidationException(
            [$column => MadValidator::ruleMessage('required', (string) ($labels[$column] ?? $column))],
            [$column],
            '',
            $known,
        );
    }

    /**
     * Nome da coluna de uma violação de NOT NULL, ou null quando a falha é outra.
     * SQLite: `NOT NULL constraint failed: tabela.coluna`; PostgreSQL: SQLSTATE
     * 23502, `null value in column "coluna"`; MySQL/MariaDB: 1048 `Column 'coluna'
     * cannot be null` e 1364 `Field 'coluna' doesn't have a default value`.
     */
    private static function _notNullColumn(\Illuminate\Database\QueryException $e): ?string
    {
        $info    = $e->errorInfo ?? [];
        $state   = (string) ($info[0] ?? $e->getCode());
        $code    = (int) ($info[1] ?? 0);
        $message = (string) ($info[2] ?? $e->getPrevious()?->getMessage() ?? $e->getMessage());

        $patterns = [];
        if (str_contains($message, 'NOT NULL constraint failed')) {
            $patterns[] = '/NOT NULL constraint failed: (?:[^\s.]+\.)*([^\s.,]+)/';
        }
        if ($state === '23502') {
            $patterns[] = '/null value in column "([^"]+)"/';
        }
        if ($code === 1048) {
            $patterns[] = "/Column '([^']+)' cannot be null/";
        }
        if ($code === 1364) {
            $patterns[] = "/Field '([^']+)' doesn't have a default value/";
        }
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $message, $m)) {
                return $m[1];
            }
        }

        return null;
    }

    /** "Já existe um registro com estes dados." */
    private static function _duplicateRecordMessage(): string
    {
        try {
            $message = mad_t('mad.error.duplicate');
        } catch (\Throwable) {
            $message = '';
        }

        // Chave ausente no catálogo o mad_t devolve a própria chave.
        return $message !== '' && $message !== 'mad.error.duplicate'
            ? $message
            : 'Já existe um registro com estes dados.';
    }

    // ── Onde cada campo grava fora da coluna do registro ─────────────────────
    //
    // O Upload Múltiplo em outra tabela, a seleção múltipla em `mode="table"` e
    // os campos de arquivo com `storage` gravam com o que o formulário recebido
    // (`__mad_form`) descreve: tabela, chave estrangeira, tabela de ligação,
    // pasta, coluna do nome. Esse formulário é o navegador quem devolve — e dá
    // para devolver o de OUTRA tela do mesmo app. A tela anota, no estado
    // cifrado (`$_known[DECLARED]['w']`), como desenhou cada um desses campos, e
    // o Salvar só grava quando o formulário recebido o descreve igual.

    /** Quantas formas de desenhar o mesmo campo a tela guarda (pasta calculada a cada render, por exemplo). */
    private const WRITE_PRINTS = 8;

    /**
     * Um campo foi desenhado com estas props: se ele grava fora da coluna do
     * registro, fica anotado como.
     *
     * @internal chamado por MadFormRegistry::register()
     *
     * @param array<string,mixed> $props as props registradas (as mesmas do formulário `__mad_form`)
     */
    public function declareWrites(string $name, array $props): void
    {
        if ($name === '' || $this->_openedBefore) {
            return;
        }
        $this->_declareInlineImage($name, $props);
        $this->_declareColumnSelection($name, $props);
        $this->_declareDateField($name, $props);
        $this->_declareAttachButton($name, $props);
        $this->_declareFileValue($name, $props);

        $print = MadUploadRules::writePrint($props);
        if ($print === null) {
            return;
        }
        $this->_openDeclared();
        // Anotação criada por uma versão anterior (tela aberta antes desta):
        // segue gravando como sempre, até ser recarregada.
        if (!is_array($this->_known[self::DECLARED]['w'] ?? null)) {
            return;
        }
        $prints = (array) ($this->_known[self::DECLARED]['w'][$name] ?? []);
        unset($prints[$print]);
        $prints[$print] = 1;
        $this->_known[self::DECLARED]['w'][$name] = array_slice($prints, -self::WRITE_PRINTS, null, true);
    }

    /**
     * Campo de data / data e hora: o tipo (e a máscara do banco, se não for a
     * padrão) fica anotado no estado (`$_known[DECLARED]['dt']`). O `get()`,
     * o `validate()` e o `getData()` convertem "21/10/2026" pelo campo mesmo
     * quando o `__mad_form` postado é de OUTRO formulário da tela — a cortina
     * lateral cujo botão fica fora do `<form>` manda o primeiro token da tela
     * (fw#463). Ver _dateProps().
     */
    private function _declareDateField(string $name, array $props): void
    {
        $type   = (string) ($props['type'] ?? '');
        $isDate = $type === 'date' || $type === 'datetime';
        if (!$isDate && !isset($this->_known[self::DECLARED]['dt'][$name])) {
            return;
        }
        $this->_openDeclared();
        if (!$isDate) {
            // A tela passou a desenhar o campo com outra tag.
            unset($this->_known[self::DECLARED]['dt'][$name]);

            return;
        }
        $mask = (string) ($props['database_mask'] ?? '');
        $this->_known[self::DECLARED]['dt'][$name] = $mask !== '' ? [$type, $mask] : $type;
    }

    /**
     * Props de data do campo (`type` date|datetime e `database_mask`), ou null
     * se o campo não é de data. O `__mad_form` postado vale primeiro; o campo
     * que ele não descreve sai do que a tela anotou no estado.
     */
    private function _dateProps(string $field): ?array
    {
        $props = MadFormRegistry::requestFieldProps($field);
        if ($props !== null) {
            return in_array($props['type'] ?? null, ['date', 'datetime'], true) ? $props : null;
        }
        $declared = $this->_known[self::DECLARED]['dt'][$field] ?? null;
        if (is_string($declared)) {
            return ['type' => $declared];
        }
        if (is_array($declared) && isset($declared[0], $declared[1])) {
            return ['type' => (string) $declared[0], 'database_mask' => (string) $declared[1]];
        }

        return null;
    }

    /**
     * Datas como a tela mostra ("21/10/2026") no formato do banco, nos campos
     * de data. Data que não existe (31/02) fica crua — a regra `date` a recusa
     * e o fillRecord() aponta o campo.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function _withDbDates(array $fields): array
    {
        foreach ($fields as $name => $value) {
            if (is_string($value) && MadFormRegistry::isDisplayDate($value)
                && ($props = $this->_dateProps((string) $name)) !== null) {
                $fields[$name] = MadFormRegistry::transformField($value, $props);
            }
        }

        return $fields;
    }

    /**
     * Campos de várias opções gravados numa coluna (`checkbox-group`,
     * `checklist`, `multi-search`…): o navegador posta a lista como JSON
     * ('["1","2","3"]') e o save() grava o CSV ('1,2,3'). A regra `max:N`
     * gerada da coluna conferia o JSON e recusava o que cabia: cinco dias da
     * semana numa coluna de 20 já davam "não pode ter mais que 20 caracteres".
     * Valida o que vai pro banco; regra `array`/`json` continua vendo a lista.
     *
     * @param  array<string, mixed>  $fields
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function _withCsvLists(array $fields, array $rules): array
    {
        foreach ($fields as $name => $value) {
            $name = (string) $name;
            if (!isset($rules[$name]) || !(is_array($value) || (is_string($value) && str_starts_with($value, '[')))) {
                continue;
            }
            $rule = is_array($rules[$name]) ? implode('|', array_filter($rules[$name], 'is_string')) : (string) $rules[$name];
            if (preg_match('/(?:^|\|)\s*(?:array|json|list)(?:$|[|:])/', $rule)) {
                continue;
            }
            $props = MadFormRegistry::requestFieldProps($name);
            if ($props !== null && MadFormRegistry::isCsvListType((string) ($props['type'] ?? ''))) {
                $fields[$name] = MadFormRegistry::transformField($value, $props);
            }
        }

        return $fields;
    }

    /**
     * Imagem guardada na PRÓPRIA coluna (sem `storage`): os limites que a tela
     * declarou — Tamanho máximo e Tipos aceitos — ficam anotados no estado
     * (`$_known[DECLARED]['i']`), com os valores.
     *
     * Esse campo não grava fora da coluna: o conteúdo chega em base64 entre os
     * valores do formulário e entra no registro pelo `fill()`. Os limites eram
     * conferidos pelo que o formulário recebido diz do campo — e sem ele (ou
     * com o de uma tela sem limite) a conferência não rodava. Com a anotação,
     * o Salvar confere pelo que ESTA tela desenhou — ver _checkUploads().
     *
     * @param array<string,mixed> $props as props registradas do campo
     */
    private function _declareInlineImage(string $name, array $props): void
    {
        $limits = MadUploadRules::inlineImageLimits($props);
        // Campo do editor de um detalhe: é coluna da LINHA, não deste
        // formulário — os limites vão para o detalhe (declareDetail).
        if ($this->_editorScope !== null) {
            if ($limits !== null) {
                $this->_editorImages[$this->_editorScope][$name] = $limits;
            } else {
                unset($this->_editorImages[$this->_editorScope][$name]);
            }

            return;
        }
        if ($limits === null) {
            // A tela passou a desenhar o campo de outro jeito (ou sem limite).
            unset($this->_known[self::DECLARED]['i'][$name]);
            if (($this->_known[self::DECLARED]['i'] ?? null) === []) {
                unset($this->_known[self::DECLARED]['i']);
            }

            return;
        }
        $this->_openDeclared();
        $this->_known[self::DECLARED]['i'][$name] = $limits;
    }

    /**
     * Seleção múltipla gravada na PRÓPRIA coluna, por vírgula: a tela anota no
     * estado (`$_known[DECLARED]['c']`) que tem esse campo, com o separador
     * (`s`, só quando não é a vírgula) e o rótulo (`l`).
     *
     * É por ela que o Salvar mescla a seleção com o que está na coluna — tira
     * só o que a tela mostrou marcado e o usuário desmarcou — mesmo sem o
     * formulário `__mad_form` (que é o navegador quem devolve) e mesmo quando o
     * campo não vem neste request — ver fillRecord().
     *
     * @param array<string,mixed> $props as props registradas do campo
     */
    private function _declareColumnSelection(string $name, array $props): void
    {
        // Campo do editor de um detalhe: é coluna da linha, não deste formulário.
        if ($this->_editorScope !== null) {
            return;
        }
        if (!self::_isColumnSelection((string) ($props['type'] ?? ''), $props)) {
            // A tela passou a desenhar o campo de outro jeito.
            unset($this->_known[self::DECLARED]['c'][$name]);
            if (($this->_known[self::DECLARED]['c'] ?? null) === []) {
                unset($this->_known[self::DECLARED]['c']);
            }

            return;
        }
        $this->_openDeclared();
        $entry     = [];
        $separator = (string) ($props['separator'] ?? '');
        if ($separator !== '' && $separator !== ',') {
            $entry['s'] = $separator;
        }
        $label = trim((string) ($props['label'] ?? ''));
        if ($label !== '') {
            $entry['l'] = $label;
        }
        $this->_known[self::DECLARED]['c'][$name] = $entry;
    }

    /**
     * O formulário recebido descreve o campo `$name` como ESTA tela o desenhou?
     * Campo que não grava fora da coluna do registro passa sempre.
     *
     * @param array<string,mixed> $props props do campo no formulário recebido
     */
    private function _writesAsDrawn(string $name, array $props, bool $log = true): bool
    {
        if (!$this->declares() || !is_array($this->_known[self::DECLARED]['w'] ?? null)) {
            return true;   // tela aberta antes desta versão: como sempre
        }
        $print = MadUploadRules::writePrint($props);
        if ($print === null || isset($this->_known[self::DECLARED]['w'][$name][$print])) {
            return true;
        }

        if ($log) {
            try {
                \Illuminate\Support\Facades\Log::warning(sprintf(
                    '[MadForm] campo "%s": o formulário recebido descreve um campo que esta tela não desenhou assim'
                    . ' (onde grava: tabela, chave estrangeira, pasta ou limites); arquivos e ligações dele não foram gravados.',
                    $name,
                ));
            } catch (\Throwable) {
                // Sem log configurado: a recusa vale do mesmo jeito.
            }
        }

        return false;
    }

    /**
     * Campos do formulário recebido que ESTA tela desenhou do mesmo jeito.
     *
     * @param array<string,mixed>|null $schema null = o formulário da requisição
     * @return array<string,array<string,mixed>>
     */
    private function _drawnUploads(?array $schema = null): array
    {
        $drawn = [];
        foreach ($schema ?? (array) MadFormRegistry::fromRequest() as $fieldName => $props) {
            if (is_array($props) && $this->_writesAsDrawn((string) $fieldName, $props, false)) {
                $drawn[$fieldName] = $props;
            }
        }

        return $drawn;
    }

    /**
     * Confere os uploads desta requisição contra o que os campos declaram
     * (MadUploadRules::check) e recusa o Salvar, com o erro no campo.
     *
     * @param array<string,mixed> $schema campos do formulário recebido
     * @param object|null         $record o registro que está sendo gravado
     */
    private function _checkUploads(array $schema, ?object $record = null): void
    {
        $drawn = $this->_drawnUploads($schema);
        // Imagem guardada na própria coluna: valem os limites que a TELA
        // declarou (estado cifrado), e não o que o formulário recebido diz do
        // campo — nem a falta dele.
        foreach ((array) ($this->_known[self::DECLARED]['i'] ?? []) as $fieldName => $limits) {
            $drawn[(string) $fieldName] = [
                'type'     => 'image',
                'accept'   => (string) ($limits['a'] ?? ''),
                'maxBytes' => (int) ($limits['b'] ?? 0),
            ];
        }

        // A imagem que a coluna JÁ tem não é conferida de novo: o campo a manda
        // de volta, inteira, em todo Salvar, e ela pode ser de antes de o limite
        // existir — salvar sem mexer na foto não pode ser recusado por ela.
        $values = $this->fields;
        if ($record instanceof \Illuminate\Database\Eloquent\Model && $record->exists) {
            foreach ($drawn as $fieldName => $props) {
                $posted = $values[$fieldName] ?? null;
                if (is_string($posted) && $posted !== '' && (string) ($props['type'] ?? '') === 'image'
                    && (string) ($props['storage'] ?? '') === '' && $posted === $record->getRawOriginal((string) $fieldName)) {
                    unset($values[$fieldName]);
                }
            }
        }

        $errors = MadUploadRules::check($drawn, $values);
        // Imagem recusada (fw#538) é erro do campo que guarda na coluna. No
        // campo com `storage` o `data:` é só a prévia: quem grava é o arquivo
        // que vem junto.
        foreach ($this->_imageRefused as $fieldName => $why) {
            if ((string) ($drawn[$fieldName]['storage'] ?? '') === '' && empty($_FILES[$fieldName])) {
                $errors[$fieldName] ??= $why;
            }
        }
        if ($errors !== []) {
            throw new MadValidationException($errors, array_keys($errors), '', $this->_knownFieldNames($this->fields));
        }
    }

    /**
     * Processa campos que dependem do registro já estar persistido (ter ID).
     * Chamado automaticamente por save() após store().
     *
     * Hooks pós-store:
     * - single-file storage="db": salva BLOB via prepared statement
     * - multi-file: salva arquivos (disco ou BLOB) conforme mode e storage
     */
    private function _afterStore(object $record): void
    {
        $schema = MadFormRegistry::fromRequest();

        if (!empty($schema)) {
            foreach ($schema as $fieldName => $props) {
                $type    = $props['type'] ?? '';
                $storage = $props['storage'] ?? '';

                // O formulário recebido diz ONDE o campo grava (tabela, chave
                // estrangeira, pasta) — e é o navegador quem o devolve. Só
                // vale o campo que ESTA tela desenhou, do mesmo jeito.
                if (!$this->_writesAsDrawn((string) $fieldName, (array) $props)) {
                    continue;
                }

                // multi-file (mode comma OU table) é tratado PRIMEIRO — senão o
                // mode="table" cairia no ramo de pivot de multi-select abaixo
                // (que sai vazio por faltar pivotModel/itemKey) e os arquivos
                // nunca seriam persistidos.
                if ($type === 'multi-file') {
                    if ($storage) {
                        $this->_processMultiFileUpload($record, $fieldName, $props);
                    }
                    continue;
                }

                // Multi-select table mode — sync pivot table
                if (($props['mode'] ?? '') === 'table') {
                    $this->_processPivotTable($record, $fieldName, $props);
                    continue;
                }

                if (!$storage) {
                    continue;
                }

                if (($type === 'file' || $type === 'image') && $storage === 'db') {
                    $this->_processBlobUpload($record, $fieldName, $props);
                }
            }
        }

        // Auto-save field-lists e detail-forms com model + foreign-key
        $this->_autoSaveDetails($record);
    }

    /**
     * Deriva a coluna FK do pai por convenção quando `foreign-key` não foi
     * informado no componente: singular da tabela do record + '_id'
     * (pessoa → pessoa_id). Usada no save (_processPivotTable) e no
     * auto-load do render (MadRenderContext::loadPivotSelected) — os dois
     * lados TÊM que derivar igual, senão o edit mostra vazio e o save grava.
     * Tabela em outro schema (`bi.grupo`) deriva do nome sem o schema
     * (grupo_id). Devolve '' quando o record não expõe tabela (não-Eloquent).
     */
    public static function derivePivotForeignKey(?object $record): string
    {
        if (!$record || !method_exists($record, 'getTable')) {
            return '';
        }
        $table = (string) $record->getTable();
        if ($table === '') {
            return '';
        }
        return \Illuminate\Support\Str::singular(\Illuminate\Support\Str::afterLast($table, '.')) . '_id';
    }

    /**
     * Chaves de uma seleção múltipla como o campo as entrega: array, JSON do
     * MadWire (`'["5","4"]'`) ou lista separada (`'5,4'`). Sem vazios nem
     * repetidos, sempre como texto.
     *
     * @return list<string>
     */
    public static function selectionKeys(mixed $value, string $separator = ','): array
    {
        if (is_string($value)) {
            $value = trim($value);
            if (str_starts_with($value, '[')) {
                $value = json_decode($value, true) ?: [];
            } else {
                $value = $value !== '' ? explode($separator !== '' ? $separator : ',', $value) : [];
            }
        }

        $keys = [];
        foreach ((array) $value as $key) {
            if (!is_scalar($key)) {
                continue;
            }
            $key = trim((string) $key);
            if ($key !== '') {
                $keys[$key] = true;
            }
        }

        return array_map('strval', array_keys($keys));
    }

    /**
     * Sincroniza a tabela de ligação (pivô) de um campo de seleção múltipla em
     * mode=table — por DIFERENÇA, ligação a ligação:
     *
     *   - sai a ligação que este formulário entregou marcada (`$_known`) e que
     *     não voltou no POST: a que a tela mostrou e o usuário desmarcou;
     *   - entra a marca que ainda não é ligação;
     *   - o resto fica como está — a linha, a chave dela e as colunas que a
     *     tela não conhece (nível, data, ordem, unidade, auditoria).
     *
     * Antes era "apaga todas as ligações do pai e insere o que veio": toda
     * gravação trocava a chave das ligações e zerava as colunas extras, e
     * bastava o campo abrir sem as marcas (leitura que falhou, opções que não
     * carregaram, fonte filtrada) para o Salvar apagar o que ninguém desmarcou.
     *
     * A remoção passa pelo Model, uma a uma: exclusão lógica, `deleting`/
     * `deleted` e a recusa do Model são respeitados. A marca cuja ligação está
     * excluída logicamente é devolvida (`restore()`), não inserida de novo — a
     * linha continua ocupando o índice único (pai + item).
     *
     * Marca que este formulário entregou e que não é mais ligação foi
     * desmarcada por outra aba (ou outra pessoa) depois: não é recriada, e o
     * usuário é avisado.
     *
     * A marca que vai virar ligação NOVA passa antes pelas regras de
     * referência do Model da ligação (ReferenceGuard): o campo só lista os
     * itens que quem salva enxerga, e a requisição alterada ligava o registro
     * a um item de outra unidade. A ligação que já existe não é conferida de
     * novo. Uma marca recusada recusa o Salvar, antes de qualquer escrita.
     * A mesma marca passa também pela consulta do Model das opções do campo
     * (_guardSelectionSource), que vale mesmo quando o Model da ligação não
     * tem `rules()`.
     *
     * @throws ReferenceViolation marca de um item que quem salva não enxerga
     */
    private function _processPivotTable(object $record, string $fieldName, array $props): void
    {
        $pivotModel = $props['pivotModel'] ?? '';
        $foreignKey = $props['foreignKey'] ?? '';
        $itemKey    = $props['itemKey']    ?? '';

        // FK do pai omitida → deriva por convenção da tabela do record.
        $fkDerived = false;
        if (!$foreignKey) {
            $foreignKey = self::derivePivotForeignKey($record);
            $fkDerived  = $foreignKey !== '';
        }

        if (!$pivotModel || !$foreignKey || !$itemKey) {
            \Illuminate\Support\Facades\Log::warning(
                "MadForm: campo '{$fieldName}' mode=table sem pivot-model/foreign-key/item-key — pivô NÃO sincronizado."
            );
            return;
        }

        // FK derivada por convenção: valida contra a tabela antes do delete —
        // um palpite errado apagaria nada e falharia o INSERT com 500 depois
        // do pai já salvo. Prop explícita errada continua estourando alto.
        if ($fkDerived) {
            try {
                $probe = new $pivotModel();
                $hasColumn = \Illuminate\Support\Facades\Schema::connection($probe->getConnectionName())
                    ->hasColumn($probe->getTable(), $foreignKey);
            } catch (\Throwable $e) {
                $hasColumn = false;
            }
            if (!$hasColumn) {
                \Illuminate\Support\Facades\Log::warning(
                    "MadForm: campo '{$fieldName}' mode=table sem foreign-key e a convenção '{$foreignKey}' não existe na pivot — informe foreign-key no componente. Pivô NÃO sincronizado."
                );
                return;
            }
        }

        $pk       = $record->getKeyName();
        $parentId = $record->$pk;

        // O navegador não mandou o campo e o código da tela não o preencheu:
        // não há escolha de ninguém para gravar. (O MadWire manda o grupo
        // sempre, inclusive vazio — `'[]'` é "nada marcado".)
        if (!array_key_exists($fieldName, $this->fields) && !array_key_exists($fieldName, $_POST)) {
            return;
        }

        // IDs selecionados (do MadWire via $this->fields, ou fallback $_POST)
        $posted = self::selectionKeys($this->fields[$fieldName] ?? $_POST[$fieldName] ?? []);

        // Nome REAL da classe: `pivot-model="TecnicoEspecialidade"` chega como
        // nome curto, e a leitura do render resolve do mesmo jeito.
        $cls = $pivotModel;
        try {
            $resolved = \Mad\Form\ModelOptionsLoader::resolveModelClass((string) $pivotModel);
            if ($resolved && class_exists($resolved)) {
                $cls = $resolved;
            }
        } catch (\Throwable $e) {}

        // O que este formulário entregou marcado para ESTE pai (null = nada:
        // registro novo, tela aberta antes desta versão, estado de outro registro).
        $known       = $this->_knownFor($fieldName, $parentId);
        $unconfirmed = $known !== null ? (array) ($this->_known[$fieldName]['u'] ?? []) : [];

        // Ligações deste pai, por item. A consulta passa pelo Model: os escopos
        // dele (exclusão lógica, unidade) valem aqui como valem na leitura.
        $alive = [];
        $links = $cls::query()->where($foreignKey, '=', $parentId)->get();
        foreach ($links as $link) {
            $alive[(string) $link->$itemKey][] = $link;
        }

        // A ligação tem chave PRÓPRIA? A tabela de ligação clássica (pai + item,
        // sem `id`) não tem: o `delete()` da instância procuraria uma coluna que
        // não existe — e, com a chave do Model apontada para o pai ou para o
        // item, apagaria ligações de OUTROS registros. Sem chave própria a
        // ligação sai pela dupla (pai, item), por consulta, como sempre saiu.
        $probe   = new $cls();
        $keyName = (string) ($probe->getKeyName() ?? '');
        $keyed   = $keyName !== '' && $keyName !== $foreignKey && $keyName !== $itemKey
            && $this->_detailHasKeyColumn($probe);
        if ($keyed) {
            $seen = [];
            foreach ($links as $link) {
                $key = $link->getKey();
                if (!is_scalar($key) || (string) $key === '' || isset($seen[(string) $key])) {
                    $keyed = false;   // chave vazia ou repetida: não identifica a ligação
                    break;
                }
                $seen[(string) $key] = true;
            }
        }

        // ── 0) As marcas que vão virar ligação: o item é de quem salva? ──────
        $entering = [];
        foreach ($posted as $itemId) {
            // (a que outra tela desmarcou não volta a ser ligação — ver o passo 2)
            $unmarked = $known !== null && array_key_exists($itemId, $known) && !isset($unconfirmed[$itemId]);
            if (!isset($alive[$itemId]) && !$unmarked) {
                $entering[] = $itemId;
            }
        }
        $refused = self::linkReferenceError($cls, (string) $foreignKey, $parentId, (string) $itemKey, $entering, trim((string) ($props['label'] ?? '')));
        if ($refused !== null) {
            ReferenceGuard::logRefused(sprintf('uma marca do campo "%s"', $fieldName));

            throw new ReferenceViolation([$fieldName => $refused], [$fieldName]);
        }
        // E pela consulta do Model das OPÇÕES do campo, quando a tela a declarou:
        // é o que barra a marca quando o Model da ligação não tem `rules()`.
        $this->_guardSelectionSource($fieldName, $entering);
        // Passou: a mensagem que um Salvar recusado deixou no campo sai da tela.
        if (isset(ReferenceGuard::columns($cls)[(string) $itemKey])) {
            $this->_passedNow[$fieldName] = true;
        }

        // ── 1) Desmarcadas: o que a tela entregou marcado e não voltou ───────
        // Sem base (`$known` null) não há o que desmarcar: "nada marcado" numa
        // tela que não mostrou as marcas não é pedido de ninguém.
        $postedSet = array_fill_keys($posted, true);
        foreach (array_keys($known ?? []) as $itemId) {
            $itemId = (string) $itemId;
            if (isset($postedSet[$itemId]) || empty($alive[$itemId])) {
                continue;
            }
            if (!$keyed) {
                $cls::query()->where($foreignKey, '=', $parentId)->where($itemKey, '=', $itemId)->delete();
                continue;
            }
            // Pelo Model, uma a uma: exclusão lógica, eventos e recusa.
            foreach ($alive[$itemId] as $link) {
                $link->delete();
            }
        }

        // ── 2) Marcadas: fica a que já é ligação, entra a que ainda não é ────
        $now     = [];   // o que a tela "tem" depois deste Salvar
        $pending = [];   // ligações criadas agora (ou ainda não confirmadas)
        $gone    = 0;    // marcas que outra tela já tinha desmarcado
        foreach ($posted as $itemId) {
            $now[$itemId] = '';

            if (isset($alive[$itemId])) {
                if (isset($unconfirmed[$itemId])) {
                    $pending[] = $itemId;
                }
                continue;
            }

            // A tela (desatualizada) ainda mostra marcado o que outra aba, ou
            // outra pessoa, já desmarcou: quem desmarcou por último decidiu. A
            // ligação que nasceu num Salvar desfeito nunca existiu — essa entra.
            if ($known !== null && array_key_exists($itemId, $known) && !isset($unconfirmed[$itemId])) {
                $gone++;
                continue;
            }

            $this->_linkPivotItem($cls, $foreignKey, $parentId, $itemKey, $itemId, $keyed, $record);
            $pending[] = $itemId;
        }

        if ($gone > 0) {
            $label = trim((string) ($props['label'] ?? ''));
            $this->warnChildRowsGone([], [], [$label !== '' ? $label : $fieldName => $gone]);
        }

        // A tela não é redesenhada depois do Salvar: ela continua mostrando o
        // que mandou — inclusive o que outra tela desmarcou, que seguirá vindo
        // a cada Salvar até ela ser recarregada.
        $this->_remember($fieldName, $parentId, $now, $record, $pending);
    }

    /**
     * As regras de referência do Model de uma tabela de ligação aceitam ligar
     * o pai a cada um destes itens? Devolve a mensagem do primeiro recusado
     * (com o rótulo do campo, quando a tela o tem), ou null.
     *
     * Só os itens que vão virar ligação NOVA devem vir aqui: a ligação que já
     * existe fica como está, mesmo apontando para um item que quem salva não
     * enxerga.
     *
     * @internal usado também por MadChecklistTrait::saveChecklist()
     *
     * @param list<int|string> $items itens (valor de `$itemKey`) a ligar
     */
    public static function linkReferenceError(string $cls, string $foreignKey, mixed $parentId, string $itemKey, array $items, string $label = ''): ?string
    {
        $guarded = $items !== [] ? ReferenceGuard::columns($cls) : [];
        if (!isset($guarded[$itemKey])) {
            return null;
        }
        // Sem rótulo da tela vale o da regra (`'coluna|Rótulo'`); sem nenhum, um
        // texto que não cita a coluna.
        $label = $label !== '' ? $label : $guarded[$itemKey];
        foreach ($items as $itemId) {
            $errors = ReferenceGuard::check($cls, null, [$itemKey => $itemId], [$itemKey => $label], [$foreignKey => $parentId]);
            if ($errors !== []) {
                return $label !== ''
                    ? (string) reset($errors)
                    : self::_text('mad.form.selection_invalid', [], 'Um dos itens marcados não pode ser gravado: ele não está na sua lista ou não existe mais.');
            }
        }

        return null;
    }

    /**
     * Liga um item ao pai na tabela de ligação. Com exclusão lógica, a ligação
     * desmarcada antes continua na tabela (e no índice único pai + item):
     * marcar de novo é devolvê-la, não inserir outra.
     */
    private function _linkPivotItem(string $cls, string $foreignKey, mixed $parentId, string $itemKey, string $itemId, bool $keyed, object $record): void
    {
        $probe = new $cls();

        // Só com a exclusão lógica LIGADA no Model (HasMadSoftDeletes sem a
        // coluna configurada apaga de vez) e com chave própria — o `restore()`
        // é da instância (ver _processPivotTable).
        $softDeletes = $keyed
            && method_exists($probe, 'restore')
            && method_exists($probe, 'trashed')
            && method_exists($probe, 'getDeletedAtColumn')
            && $probe->getDeletedAtColumn();
        if ($softDeletes) {
            $trashed = $cls::onlyTrashed()
                ->where($foreignKey, '=', $parentId)
                ->where($itemKey, '=', $itemId)
                ->first();
            if ($trashed && $trashed->trashed()) {
                $trashed->restore();

                return;
            }
        }

        $probe->$foreignKey = $parentId;
        $probe->$itemKey    = $itemId;
        // A ligação vai para a unidade do registro (fw#483).
        \Mad\Database\ParentUnit::fill($probe, $record);
        $probe->save();
    }

    /**
     * Salva um arquivo como BLOB base64 no banco de dados.
     * Requer que o record já esteja persistido (tem ID).
     *
     * Suporta MySQL (LONGBLOB), PostgreSQL (BYTEA), SQL Server (VARBINARY), Oracle (BLOB).
     */
    private function _processBlobUpload(object $record, string $fieldName, array $props): void
    {
        $removed    = $_POST['__mad_file_removed'] ?? [];
        $nameColumn = $props['nameColumn'] ?? '';

        // Mesma base do arquivo no disco (_processDiskFile, fw#160 → fw#162): o
        // que esta tela tem no campo — a impressão digital do arquivo que ELA
        // gravou, ou nenhum arquivo depois de ela remover. O campo não é
        // redesenhado depois do Salvar: a marca de removido e o arquivo
        // escolhido seguem indo em todo Salvar. Sem base (primeiro Salvar da
        // tela, tela aberta antes desta versão): como sempre.
        $parentId = self::_existingKey($record);
        $base     = $this->_fileBase($fieldName, $parentId);

        // Arquivo removido pelo usuário
        if (!empty($removed[$fieldName])) {
            if ($base !== null && $base['path'] === '') {
                // Esta tela já removeu (ou nunca mostrou arquivo): a marca que
                // sobrou não apaga o que outra aba enviou depois.
                return;
            }
            if ($base !== null && $base['hash'] !== '') {
                $now = $this->_storedBlobHash($record, $fieldName);
                if ($now !== '' && !hash_equals($base['hash'], $now)) {
                    // O arquivo que esta tela gravou já foi trocado por outra aba
                    // (ou outra pessoa): não é ele que sai. Avisa.
                    $this->warnChildRowsGone([], [$base['path']]);
                    $this->_remember($fieldName, $parentId, [], $record, ['']);

                    return;
                }
            }
            if ($nameColumn) {
                $record->$nameColumn = null;
            }
            unset($record->$fieldName);
            $record->save();
            // Limpa o BLOB no banco via NULL
            $this->_saveBlobToDb($record, $fieldName, '');
            if (isset($this->_known[self::DB_FILES][$fieldName])) {
                $this->_afterCommit($record, function () use ($fieldName): void {
                    $this->fields[$fieldName] = '';
                    $this->_dataCache = null;
                });
            }
            // Daqui em diante esta tela não mostra arquivo ('' = remoção não
            // confirmada até a transação confirmar).
            $this->_remember($fieldName, $parentId, [], $record, ['']);
            return;
        }

        // Sem arquivo novo enviado → mantém existente
        if (empty($_FILES[$fieldName]['tmp_name'])
            || $_FILES[$fieldName]['error'] !== UPLOAD_ERR_OK) {
            return;
        }

        $tmpPath   = (string) $_FILES[$fieldName]['tmp_name'];
        $cleanName = $this->_sanitizeUploadName((string) $_FILES[$fieldName]['name']);

        // O mesmo arquivo que esta tela já gravou: não é troca.
        if ($this->_blobResent($record, $fieldName, $tmpPath)) {
            $now = $this->_storedBlobHash($record, $fieldName);
            if ($now === '' || !hash_equals($base['hash'], $now)) {
                // …e ele não está mais no registro: outra aba já o trocou ou removeu.
                $this->warnChildRowsGone([], [$base['path']]);
            }

            return;
        }

        $raw     = (string) file_get_contents($tmpPath);
        $content = base64_encode($raw);

        // Atualiza nome do arquivo via ORM (o nome sanitizado, como no
        // _processFileUploads — nunca o cru do POST).
        if ($nameColumn) {
            $record->$nameColumn = $cleanName;
            // Evita que o ORM tente gravar o campo BLOB (vai por prepared statement)
            unset($record->$fieldName);
            $record->save();
        }

        // Grava BLOB via prepared statement (driver-specific)
        $this->_saveBlobToDb($record, $fieldName, $content);

        // A tela passa a "ter" este arquivo (com a impressão digital, para
        // reconhecer o reenvio), e o `<mad-file-field>` fica sabendo que ele
        // foi gravado (op `files_saved`, depois de a transação confirmar):
        // deixa de mandá-lo a cada Salvar, e o Remover passa a valer para ele.
        $label = $cleanName !== '' ? $cleanName : $fieldName;
        $this->_remember($fieldName, $parentId, [$label => sha1($raw)], $record, [$label]);
        $uid = ($props['type'] ?? '') === 'file' ? ($this->_newFileIds($fieldName, 1)[0] ?? '') : '';
        if ($uid !== '' && $parentId !== null) {
            $saved = ['uid' => $uid, 'key' => $label, 'name' => $label, 'url' => ''];
            $ref   = \Mad\Service\MadDbFile::reference($record, $fieldName, (string) $nameColumn, true);
            if ($ref !== null) {
                $type  = \Mad\Service\MadDbFile::inlineType($raw);
                $entry = ['r' => $ref, 't' => $type, 'c' => \Mad\Service\MadDbFile::version($ref, $content)];
                // Gravado de verdade: a ação seguinte, nesta mesma tela, já lê este arquivo.
                $this->_afterCommit($record, function () use ($fieldName, $entry): void {
                    $this->_known[self::DB_FILES][$fieldName] = $entry;
                    $this->fields[$fieldName] = $this->_dbFileMarker($this->_known[self::DB_FILES][$fieldName]);
                    $this->_dataCache = null;
                });
                $saved['url'] = $this->_dbFileUrl($fieldName, $entry, false);
                if ($type !== '') {
                    $saved['preview'] = $this->_dbFileUrl($fieldName, $entry, true);
                }
            }
            $this->_announceSavedFiles($fieldName, [$saved], $record);
        }
    }

    /**
     * Grava conteúdo base64 em uma coluna BLOB via prepared statement.
     * Suporta MySQL, PostgreSQL, SQLite, SQL Server, Oracle.
     */
    private function _saveBlobToDb(object $record, string $column, string $base64Content): void
    {
        $pk      = $record->getKeyName();
        $pkValue = $record->$pk;
        $table   = $record->getTable();
        $dbConn  = \Illuminate\Support\Facades\DB::connection($record->getConnectionName());
        $conn    = $dbConn->getPdo();
        $driver  = $dbConn->getDriverName();

        // String vazia → NULL (remoção de arquivo)
        $value = $base64Content !== '' ? $base64Content : null;

        if (in_array($driver, ['sqlsrv', 'dblib'])) {
            $stmt = $conn->prepare(
                "UPDATE {$table} SET {$column} = " . ($value ? "CONVERT(varbinary(max), ?)" : "NULL") . " WHERE {$pk} = ?"
            );
            if ($value) {
                $stmt->bindParam(1, $value, \PDO::PARAM_LOB);
                $stmt->bindParam(2, $pkValue);
            } else {
                $stmt->bindParam(1, $pkValue);
            }
            $stmt->execute();
        } elseif ($driver === 'oci') {
            $attr = $value ? 'empty_blob()' : 'NULL';
            $stmt = $conn->prepare(
                "UPDATE {$table} SET {$column} = {$attr} WHERE {$pk} = ? RETURNING {$column} INTO ?"
            );
            $blob = null;
            $stmt->bindParam(1, $pkValue);
            $stmt->bindParam(2, $blob, \PDO::PARAM_LOB);
            $stmt->execute();
            if ($value) {
                fwrite($blob, $value);
                fclose($blob);
            }
        } else {
            // MySQL, PostgreSQL, SQLite, Firebird
            $stmt = $conn->prepare("UPDATE {$table} SET {$column} = ? WHERE {$pk} = ?");
            $stmt->bindParam(1, $value, $value ? \PDO::PARAM_LOB : \PDO::PARAM_NULL);
            $stmt->bindParam(2, $pkValue);
            $stmt->execute();
        }
    }

    /**
     * Carrega um BLOB do banco para um arquivo temporário.
     * Útil no onEdit() para que o formulário possa referenciar o arquivo existente.
     *
     *   $this->form->loadBlob($record, 'conteudo_arquivo', 'nome_arquivo');
     *   $this->form->fill($record);
     */
    public function loadBlob(object $record, string $blobColumn, string $nameColumn): ?string
    {
        $pk      = $record->getKeyName();
        $pkValue = $record->$pk;
        $table   = $record->getTable();
        $conn    = \Illuminate\Support\Facades\DB::connection($record->getConnectionName())->getPdo();

        $stmt = $conn->prepare(
            "SELECT {$blobColumn}, {$nameColumn} FROM {$table} WHERE {$pk} = ?"
        );
        $stmt->bindParam(1, $pkValue);
        $stmt->execute();
        $row = $stmt->fetch(\PDO::FETCH_NUM);

        if (!$row || !$row[0]) {
            return null;
        }

        // Cópia de trabalho via Storage (disco mad_tmp) — chave relativa, com
        // nome dado pelo servidor. O nome do arquivo está em `$nameColumn`.
        $key = \Mad\Service\MadDbFile::copyOf(\Mad\Service\MadDbFile::bytes($row[0]), [
            (string) $record->getConnectionName(), $table, (string) $pkValue, $blobColumn,
        ]);

        $record->$blobColumn = $key;
        // A chave é para a tela: gravar o registro não a leva para a coluna.
        if ($record instanceof \Illuminate\Database\Eloquent\Model) {
            $record->syncOriginalAttribute($blobColumn);
        }

        return $key;
    }

    // ── Botão de anexo (`<mad-attach-btn>`) ─────────────────────────────────
    //
    // Grava como o Upload Múltiplo, mas só ACRESCENTA: ele não mostra o que já
    // está gravado, então o arquivo que não volta dele não foi tirado por
    // ninguém. Clicado depois de salvar, o X dele só limpa a escolha. E o
    // arquivo escolhido fica nele depois do Salvar e vem de novo no seguinte: o
    // que ele já gravou nesta tela é reconhecido e não se repete.

    /**
     * A tela anota o que cada Upload dela é (`$_known[DECLARED]['ab']`): 0 = a
     * lista do Upload Múltiplo, 1 = o botão, 2 = ela já desenhou os dois com este
     * nome. Sem anotação, a tela é de antes dela.
     *
     * @param array<string,mixed> $props as props registradas do campo
     */
    private function _declareAttachButton(string $name, array $props): void
    {
        if (($props['type'] ?? '') !== 'multi-file') {
            return;
        }
        $this->_openDeclared();
        $is    = empty($props['attachBtn']) ? 0 : 1;
        $noted = $this->_known[self::DECLARED]['ab'][$name] ?? null;
        if ($noted === null && $is === 1 && isset($this->_known[$name]['k'], $this->_known[$name]['a'])) {
            // Tela de antes da anotação, já salva: era o botão, que nada mostra.
            $this->_known[$name]['k'] = array_diff_key($this->_known[$name]['k'], $this->_known[$name]['a']);
        }
        $noted ??= $is;
        $this->_known[self::DECLARED]['ab'][$name] = $noted === $is ? $is : 2;
    }

    /**
     * O que é o Upload `$name` neste Salvar (0, 1, 2 ou null — ver
     * _declareAttachButton). Quem diz é o estado da tela. Só numa tela que tem os
     * dois com o mesmo nome o formulário recebido (`$props`) desempata, e só para
     * o lado do botão, que nunca apaga.
     *
     * @param array<string,mixed> $props
     */
    private function _attachButtonKind(string $name, array $props): ?int
    {
        $kind = $this->_known[self::DECLARED]['ab'][$name] ?? null;

        return $kind === 2 && !empty($props['attachBtn']) ? 1 : $kind;
    }

    /**
     * O que o botão `$name` já gravou nesta tela e continua gravado (`$alive`):
     * caminho => impressões dos arquivos gravados nele, na ordem. A última é a do
     * que está no disco: com `file-name="original"` ou `"record"`, arquivos de
     * mesmo nome gravam no mesmo caminho.
     *
     * @param  array<string,true>         $alive
     * @return array<string,list<string>>
     */
    private function _attachedFiles(string $name, mixed $parentId, array $alive): array
    {
        return $this->_knownFor($name, $parentId) === null
            ? []
            : array_intersect_key((array) ($this->_known[$name]['a'] ?? []), $alive);
    }

    /** Impressão de um arquivo enviado: nome e conteúdo. */
    private static function _uploadPrint(string $name, string $tmpPath): string
    {
        return sha1($name . "\0" . sha1_file($tmpPath));
    }

    /**
     * Impressão de cada arquivo recebido ('' = arquivo da lista, que tem
     * identificador, numa página que não gravou nada sem ser avisada).
     *
     * @param  array<string,mixed> $files `$_FILES` do campo
     * @param  list<string>        $ids   identificadores dos arquivos da lista
     * @param  bool                $all   confere também os que têm identificador
     * @return array<int,string> pelo índice do envio
     */
    private static function _sentFiles(array $files, int $count, array $ids, bool $all): array
    {
        $prints = [];
        for ($i = 0; $i < $count; $i++) {
            if (empty($files['tmp_name'][$i]) || $files['error'][$i] !== UPLOAD_ERR_OK) {
                continue;
            }
            $prints[$i] = $all || ($ids[$i] ?? '') === '' ? self::_uploadPrint((string) $files['name'][$i], $files['tmp_name'][$i]) : '';
        }

        return $prints;
    }

    /**
     * Quais dos arquivos recebidos (_sentFiles) já são anexos gravados: não
     * viram outro. Os demais são novos. Quem diz é a impressão, e não o
     * caminho: o arquivo pode estar gravado com outro nome.
     *
     * @param  array<int,string>          $prints
     * @param  array<string,list<string>> $attached o que a página já gravou, por caminho
     * @return array<int,bool>
     */
    private static function _attachPlan(array $prints, array $attached): array
    {
        $plan = [];
        foreach ($prints as $i => $print) {
            $plan[$i] = false;
            foreach ($print === '' ? [] : array_keys($attached) as $key) {
                $at = array_search($print, $attached[$key], true);
                if ($at !== false) {
                    unset($attached[$key][$at]);   // cada anexo responde por um arquivo
                    $plan[$i] = true;
                    break;
                }
            }
        }

        return $plan;
    }

    /**
     * O HTML foi entregue em resposta a um pedido que trouxe arquivos: quem os
     * manda troca a tela por ele. O botão volta vazio — o mesmo arquivo escolhido
     * de novo é outro anexo — e o que ele gravou passa a ser da lista de mesmo
     * nome, se a tela a mostra. Numa tela só com o botão nada entra em `k`: ele
     * não mostra o que gravou.
     */
    private function _attachButtonsRedrawn(): void
    {
        foreach (array_keys($_FILES) as $name) {
            if (isset($this->_known[$name]['k'], $this->_known[$name]['a'])) {
                if (($this->_known[self::DECLARED]['ab'][$name] ?? null) !== 1) {
                    $this->_known[$name]['k'] += array_fill_keys(array_keys($this->_known[$name]['a']), '');
                }
                unset($this->_known[$name]['a']);
            }
        }
    }

    /**
     * O arquivo recebido e onde a linha dele entra. O arquivo é o do envio, e não
     * o nome nem o conteúdo: dois iguais escolhidos de propósito são dois anexos.
     */
    private static function _addedUploadKey(object $child, string $foreignKey, mixed $parentId, string $fieldName, int $i, string $tmpPath): string
    {
        return implode("\0", [get_class($child), self::_recordHome($child), $foreignKey, (string) $parentId, $fieldName, $i, $tmpPath]);
    }

    /** A linha que o arquivo já criou neste pedido, se continua neste pai: a de um Salvar desfeito não serve. */
    private function _addedUpload(string $slot, string $foreignKey, mixed $parentId): ?object
    {
        $child = $this->_uploadsAdded[$slot] ?? null;

        return $child !== null && $child->newQuery()->whereKey($child->getKey())->where($foreignKey, $parentId)->exists() ? $child : null;
    }

    /**
     * Processa upload de múltiplos arquivos.
     *
     * storage="disk":
     *   mode="comma": salva arquivos no disco, grava caminhos separados por vírgula.
     *   mode="table": salva arquivos no disco, cria registro por arquivo na tabela relacionada.
     *
     * storage="db":
     *   mode="table": salva BLOB base64 por arquivo na tabela relacionada.
     */
    private function _processMultiFileUpload(object $record, string $fieldName, array $props): void
    {
        $storage    = $props['storage'] ?? 'disk';
        $mode       = $props['mode'] ?? 'comma';
        $nameColumn = $props['nameColumn'] ?? '';

        if (!in_array($storage, ['disk', 'db'])) {
            return;
        }

        // Lista (0), botão de anexo (1), os dois na tela (2), tela de antes (null).
        $button = $this->_attachButtonKind($fieldName, $props);

        // ── mode=comma: a lista de caminhos mora na coluna do próprio registro ──
        //
        // Parte do que está na coluna AGORA (o registro lido neste Salvar; o
        // fillRecord() não a regrava): sai o arquivo que o campo MOSTROU
        // (`$_known`, gravado pelo Blade) e que não voltou entre os mantidos,
        // entram os novos, e o resto fica onde está. Antes a coluna recebia
        // "mantidos + novos" desta tela: a aba que ficou aberta tirava da
        // coluna o arquivo que outra aba tinha anexado (órfão no disco) e
        // devolvia o caminho do arquivo que outra aba tinha removido.
        if ($mode === 'comma' && $storage === 'disk') {
            $pk       = method_exists($record, 'getKeyName') ? $record->getKeyName() : 'id';
            $parentId = $record->$pk ?? null;

            // O que está na coluna agora, na ordem em que está.
            $rawValue = (string) ($record->$fieldName ?? '');
            $current  = [];
            foreach (explode(',', $rawValue) as $path) {
                $path = trim($path);
                if ($path !== '' && !in_array($path, $current, true)) {
                    $current[] = $path;
                }
            }
            $currentSet = array_fill_keys($current, true);

            // O que a pessoa tirou (MadFormUploadList). O arquivo sai do disco
            // quando a transação confirmar: se o Salvar falhar depois, a coluna
            // volta a listá-lo — e ele tem de estar lá.
            $final = [];
            $taken = $this->_takenOff($fieldName, array_map(static fn (string $path): array => [$path, null], $current));
            foreach ($current as $i => $path) {
                if (isset($taken[$i])) {
                    $this->_discardUploadOf($record, $fieldName, $path, false);
                } else {
                    $final[] = $path;
                }
            }
            $keptShown = $button === 1 ? [] : $this->_stillShown($fieldName, $final);

            // Arquivo que o campo (desatualizado) ainda mostra e que outra tela
            // já removeu: não volta para a coluna — o arquivo não existe mais.
            // O usuário é avisado. (O caminho que o campo nunca mostrou não entra
            // na coluna: o navegador só mantém o que o servidor entregou.)
            if ($missing = $this->_missingFiles($fieldName, $currentSet)) {
                $this->warnChildRowsGone([], array_values($missing));
            }

            // O que o botão já gravou (e, sendo só ele, tudo o que está na coluna).
            $attached = $button ? $this->_attachedFiles($fieldName, $parentId, $currentSet) : [];
            if ($button === 1) {
                $attached += array_fill_keys($current, []);
            }
            $untold   = $button === 1 ? [] : $this->_filesUntold($fieldName, $record, $final);
            $told     = [];   // gravados que a resposta conta à página

            // Novos uploads
            $newPaths = [];
            $saved    = [];   // o que o campo recebe de volta (files_saved)
            $prints   = [];
            $files = $_FILES[$fieldName] ?? [];
            if (!empty($files['tmp_name']) && is_array($files['tmp_name'])) {
                $count = count($files['tmp_name']);
                $ids   = $button === 1 ? [] : $this->_newFileIds($fieldName, $count);
                $prints = self::_sentFiles($files, $count, $ids, $untold !== [] || ($button === 2 && $attached));
                foreach (self::_attachPlan($prints, $attached + $untold) as $i => $has) {
                    if ($has) {
                        // O arquivo que continuou no campo: já está gravado. A página
                        // que o manda com identificador fica sabendo disso.
                        $filePath = ($ids[$i] ?? '') !== '' ? (self::_tellFile($untold, $prints[$i], null) ?? self::_tellFile($attached, $prints[$i], null)) : null;
                        if ($filePath !== null) {
                            $newPaths[] = $filePath;
                            $told[]     = [$filePath, null];
                            $label      = self::_storedFileLabel($filePath);
                            $saved[]    = ['uid' => $ids[$i], 'key' => $filePath, 'name' => $label, 'url' => self::_storedFileUrl($filePath, $label, $record), 'preview' => self::_storedFilePreview($filePath, $record)];
                        }
                        continue;
                    }
                    $print = $prints[$i];
                    // _storeUpload sanitiza o nome e bloqueia extensoes proibidas.
                    $upload = $this->_optimizedUpload($files['tmp_name'][$i], $props);
                    try {
                        $filePath = $this->_storeUpload($upload['path'], $files['name'][$i], $props, $record, $record, $fieldName, $final);   // relativo (banco)
                    } finally {
                        $this->_releaseUpload($upload);
                    }
                    if ($filePath === null) {
                        continue;
                    }
                    $loose = ($ids[$i] ?? '') === '';   // a resposta não tem como contar à página que ele foi gravado
                    if ($loose && $button !== 0) {
                        $attached[$filePath][] = $print;
                    }
                    if ($loose && !$button) {
                        $untold[$filePath][] = $print;
                    }
                    if (!$loose) {
                        self::_tellFile($untold, $print, $filePath);
                        $told[] = [$filePath, null];
                    }
                    if (!$loose || !$button) {
                        $newPaths[] = $filePath;
                    }
                    if (!in_array($filePath, $final, true)) {
                        $final[] = $filePath;
                    }

                    $label   = self::_storedFileLabel($filePath);
                    $saved[] = ['uid' => $ids[$i] ?? '', 'key' => $filePath, 'name' => $label, 'url' => self::_storedFileUrl($filePath, $label, $record), 'preview' => self::_storedFilePreview($filePath, $record)];
                }
            }

            // Nada mudou: a coluna não é regravada (fica com o texto que tinha).
            if ($final !== $current) {
                $record->$fieldName = !empty($final) ? implode(',', $final) : null;
                $record->save();
            }

            // O campo passa a "ter" os mantidos e os recém-gravados: a tela não
            // é redesenhada depois do Salvar, e é a resposta que conta ao campo
            // que eles já estão gravados (files_saved). Sem isto ele os mandava
            // de novo no Salvar seguinte.
            $this->_announceUploads($fieldName, $saved, $record);
            if ($button) {
                $this->_noteAttached($fieldName, $record, $prints);
            }
            $this->_noteUploadList($fieldName, $record, $told, $this->_untoldStillHeld($fieldName, $untold, $prints), $missing);
            if (!$this->_isPageRecord($fieldName)) {
                return;   // a página mostra a lista de outro registro, e continua mostrando
            }
            $this->_remember($fieldName, $parentId, array_fill_keys(array_merge($keptShown, $newPaths), ''), $record);
            if ($attached && isset($this->_known[$fieldName])) {
                $this->_known[$fieldName]['a'] = $attached;
            }

            // O valor que o formulário guarda para o campo passa a ser o que a
            // tela tem (só quando a transação confirmar): é dele que o campo se
            // desenha quando a tela é redesenhada inteira — sem isto o arquivo
            // recém-gravado sumia do campo redesenhado.
            $has    = array_fill_keys(array_merge($keptShown, $newPaths, array_keys($attached)), true);
            $screen = implode(',', array_values(array_filter($final, static fn (string $path): bool => isset($has[$path]))));
            $before = $this->fields[$fieldName] ?? '';
            if (!is_scalar($before) || (string) $before !== $screen) {
                $this->_afterCommit($record, function () use ($fieldName, $screen): void {
                    $this->fields[$fieldName] = $screen !== '' ? $screen : null;
                });
            }

            return;
        }

        // ── mode=table: registros na tabela filha ──────────────────────────
        if ($mode === 'table') {
            $model      = $props['model'] ?? '';
            $foreignKey = $props['foreignKey'] ?? '';
            $pathColumn = $props['pathColumn'] ?? '';

            if (!$model || !$foreignKey || !$pathColumn) {
                return;
            }

            $pk       = $record->getKeyName();
            $parentId = $record->$pk;

            // Reconciliação na edição (disk): mantém os arquivos existentes
            // enviados em __mad_existing_files e deleta (linha + arquivo no disco)
            // os que o usuário removeu. Sem isto, a edição nunca apagava anexos
            // antigos e re-uploads duplicavam.
            //
            // "Removeu" = a página mostrou aquele anexo, deste registro, e ele não
            // voltou entre os mantidos (MadFormUploadList).
            $newPaths  = [];
            $keptShown = [];   // mantidos que o campo de fato mostrou
            $alive     = [];   // o que está gravado para este pai
            $removed   = [];   // o que este Salvar tirou
            $missing   = [];   // o que a página ainda mostra e outra tela já removeu
            $rows      = [];   // caminho (ou `id:<chave>`) => linha
            if ($storage === 'disk' && $button === 1) {
                $alive = array_fill_keys(array_map('strval', $model::where($foreignKey, $parentId)->pluck($pathColumn)->all()), true);
            } elseif ($storage === 'disk') {
                $children = $model::where($foreignKey, $parentId)->get();
                $stored   = [];
                foreach ($children as $i => $existingChild) {
                    $cp = (string) ($existingChild->$pathColumn ?? '');
                    if ($cp !== '') {   // sem arquivo: não é linha deste campo
                        $stored[$i] = [$cp, $existingChild->getKey()];
                        $alive[$cp] = true;
                    }
                }
                $missing = $this->_missingFiles($fieldName, $alive);
                $taken   = $this->_takenOff($fieldName, $stored);
                foreach ($stored as $i => [$cp]) {
                    $existingChild = $children[$i];
                    // Linha primeiro: o Model que recusa a exclusão fica com o arquivo.
                    if (!isset($taken[$i]) || $existingChild->delete() === false) {
                        $rows[$cp] = $existingChild;
                        if (isset($taken[$i])) {
                            $this->_filesKept['stay'] = true;
                        }
                        continue;
                    }
                    // O arquivo sai do disco quando a transação confirmar: se o
                    // Salvar falhar depois, a linha volta — com o arquivo dela.
                    $this->_discardUploadOf($existingChild, $pathColumn, $cp);
                    $removed[$cp] = true;
                    $this->_rowTouched('gone', $existingChild, $foreignKey, $parentId);
                }
                $alive     = array_fill_keys(array_keys($rows), true);
                $keptShown = $this->_stillShown($fieldName, array_map('strval', array_keys($rows)));

                // Anexo que o campo (desatualizado) ainda mostra e que outra tela
                // já removeu: não há o que regravar — o arquivo não existe mais.
                // O usuário é avisado, pelo nome que o campo mostrava.
                if ($missing) {
                    $this->warnChildRowsGone([], array_values($missing));
                }
            } elseif ($storage === 'db') {
                $stored = [];
                // Sem a coluna do conteúdo, que pode ser grande.
                foreach ($model::where($foreignKey, $parentId)->get(array_values(array_filter([(new $model())->getKeyName(), $nameColumn]))) as $child) {
                    $alive['id:' . $child->getKey()] = true;
                    $rows['id:' . $child->getKey()]  = $child;
                    $stored[] = ['id:' . $child->getKey(), $child->getKey()];
                }
                // No banco o campo não mostra os anexos ao abrir, nem os tira.
                if ($button !== 1 && $this->_takenOff($fieldName, $stored)) {
                    $this->_filesKept['stay'] = true;
                }
            }
            $attached = $button ? $this->_attachedFiles($fieldName, $parentId, $alive) : [];

            $files  = $_FILES[$fieldName] ?? [];
            $count  = (!empty($files['tmp_name']) && is_array($files['tmp_name'])) ? count($files['tmp_name']) : 0;
            $ids    = $button === 1 ? [] : $this->_newFileIds($fieldName, $count);
            $saved  = [];   // o que o campo recebe de volta (files_saved)
            $labels = [];   // caminho => nome exibido no campo (_uploadKeys)
            foreach ($keptShown as $cp) {
                $label       = $this->_known[$fieldName]['k'][$cp] ?? '';
                $labels[$cp] = is_string($label) ? $label : '';
            }
            $untold = $button === 1 ? [] : $this->_filesUntold($fieldName, $record, array_map('strval', array_keys($alive)));
            $told   = [];   // gravados que a resposta conta à página
            $prints = self::_sentFiles($files, $count, $ids, $untold !== [] || ($button === 2 && $attached));
            foreach (self::_attachPlan($prints, $attached + $untold) as $i => $has) {
                $loose = ($ids[$i] ?? '') === '';   // a resposta não tem como contar à página que ele foi gravado
                if ($has) {
                    // O arquivo que continuou no campo: já está gravado. A página
                    // que o manda com identificador fica sabendo disso.
                    $key = $loose ? null : (self::_tellFile($untold, $prints[$i], null) ?? self::_tellFile($attached, $prints[$i], null));
                    if ($key !== null && isset($rows[$key])) {
                        $row     = $rows[$key];
                        $label   = $nameColumn ? (string) $row->$nameColumn : self::_storedFileLabel($key);
                        $told[]  = [$key, $row->getKey()];
                        $saved[] = $storage === 'disk'
                            ? ['uid' => $ids[$i], 'key' => $key, 'name' => $label, 'url' => self::_storedFileUrl($key, $label, $row), 'preview' => self::_storedFilePreview($key, $row)]
                            : ['uid' => $ids[$i], 'key' => $key, 'name' => $label, 'url' => ''];
                        if ($storage === 'disk') {
                            $newPaths[]   = $key;
                            $labels[$key] = $label;
                        }
                    }
                    continue;
                }
                $originalName = $files['name'][$i];
                $print        = $prints[$i];
                // Sanitiza upfront — usado tanto no fs quanto no nameColumn.
                $cleanName    = $this->_sanitizeUploadName($originalName);

                // O código da tela pode gravar dois registros com o mesmo
                // formulário. Com a mesma chave nas duas tabelas, os anexos dos
                // dois são os mesmos: a linha que este arquivo já criou serve.
                $slot  = self::_addedUploadKey(new $model(), $foreignKey, $parentId, $fieldName, $i, (string) $files['tmp_name'][$i]);
                $child = $this->_addedUpload($slot, $foreignKey, $parentId);
                $added = $child === null;
                if ($added) {
                    $child = new $model();
                    $child->$foreignKey = $parentId;
                    // O anexo vai para a unidade do registro (fw#483).
                    \Mad\Database\ParentUnit::fill($child, $record);

                    if ($nameColumn) {
                        $child->$nameColumn = $cleanName;
                    }

                    // Metadados do upload (original_name / size / mime_type / disk).
                    // Tabelas de anexo do mundo real declaram essas colunas NOT NULL
                    // — antes o INSERT saía só com (fk, name, path) e estourava
                    // "NOT NULL constraint failed: ticket_attachments.original_name",
                    // empurrando o dev pro upload manual. Mapeamento explícito via
                    // props (`original-name-column` etc.) ou, sem prop, por
                    // CONVENÇÃO quando a coluna existe na tabela filha.
                    // Imagem otimizada (fórum #269): o tamanho gravado é o do arquivo que vai
                    // para o disco. Só `storage="disk"`; no banco o arquivo segue como veio.
                    $upload = $storage === 'disk'
                        ? $this->_optimizedUpload((string) $files['tmp_name'][$i], $props)
                        : ['path' => (string) $files['tmp_name'][$i], 'size' => 0, 'temp' => false];
                    try {
                        $this->_fillUploadMeta($child, $props, [
                            'original' => $originalName,
                            'size'     => $upload['temp'] ? $upload['size'] : (int) ($files['size'][$i] ?? 0),
                            'mime'     => (string) ($files['type'][$i] ?? ''),
                            'tmp'      => $upload['path'],
                        ]);

                        if ($storage === 'disk') {
                            $filePath = $this->_storeUpload($upload['path'], $originalName, $props, $record, $child, $pathColumn, [], $removed);   // relativo (banco)
                            if ($filePath === null) {
                                continue;
                            }
                        }
                    } finally {
                        $this->_releaseUpload($upload);
                    }
                } elseif ($storage === 'disk') {
                    $filePath = (string) $child->$pathColumn;
                }

                if ($storage === 'disk') {
                    if ($added) {
                        $child->$pathColumn = $filePath;
                        $child->save();
                    }
                    // Uma linha, um arquivo: na reaproveitada a impressão fica uma vez só,
                    // porque cada uma responde por um arquivo (_attachPlan).
                    if ($loose && $button !== 0) {
                        $attached[$filePath] = $added ? [...($attached[$filePath] ?? []), $print] : [$print];
                    }
                    if ($loose && !$button) {
                        $untold[$filePath] = $added ? [...($untold[$filePath] ?? []), $print] : [$print];
                    }
                    if (!$loose || !$button) {
                        $newPaths[] = $filePath;
                    }
                    if (!$loose) {
                        $told[] = [$filePath, $child->getKey()];
                    }

                    $label   = $nameColumn ? $cleanName : self::_storedFileLabel($filePath);
                    $saved[] = ['uid' => $ids[$i] ?? '', 'key' => $filePath, 'name' => $label, 'url' => self::_storedFileUrl($filePath, $label, $child), 'preview' => self::_storedFilePreview($filePath, $child)];
                    $labels[$filePath] = $label;
                } elseif ($storage === 'db') {
                    if ($added) {
                        $child->save();
                        $content = base64_encode(file_get_contents($files['tmp_name'][$i]));
                        $this->_saveBlobToDb($child, $pathColumn, $content);
                    }

                    if ($loose && $button !== 0) {
                        $attached['id:' . $child->getKey()] = [$print];
                    }
                    if ($loose && !$button) {
                        $untold['id:' . $child->getKey()] = [$print];
                    }
                    if (!$loose) {
                        $told[] = ['id:' . $child->getKey(), $child->getKey()];
                    }

                    // No banco não há caminho: o campo recebe a chave da linha.
                    $saved[] = ['uid' => $ids[$i] ?? '', 'key' => 'id:' . $child->getKey(), 'name' => $cleanName, 'url' => ''];
                }

                // Uma Lista de itens / Detail Form sobre a mesma tabela é gravada
                // logo depois (_autoSaveDetails): esta linha não "faltou" no
                // formulário dela — acabou de nascer.
                $this->_rowTouched('created', $child, $foreignKey, $parentId);
                if ($added && $child->exists) {
                    $this->_uploadsAdded[$slot] = $child;
                }
            }

            // O campo passa a "ter" os anexos mantidos e os recém-gravados: a tela
            // não é redesenhada depois do Salvar, e é a resposta que conta ao
            // campo que eles já estão gravados (files_saved). Daí em diante ele
            // os manda entre os mantidos — não de novo como arquivo novo, o que
            // fazia cada Salvar apagar a linha do envio anterior e criar outra.
            $this->_announceUploads($fieldName, $saved, $record);
            if ($button) {
                $this->_noteAttached($fieldName, $record, $prints);
            }
            $this->_noteUploadList($fieldName, $record, $told, $this->_untoldStillHeld($fieldName, $untold, $prints), $missing);
            if (!$this->_isPageRecord($fieldName)) {
                return;   // a página mostra a lista de outro registro, e continua mostrando
            }
            if ($storage === 'disk' || $button) {
                $this->_remember($fieldName, $parentId, self::_uploadKeys(array_merge($keptShown, $newPaths), $labels), $record);
            }
            if ($attached && isset($this->_known[$fieldName])) {
                $this->_known[$fieldName]['a'] = $attached;
            }
        }
    }

    /**
     * Valida os campos do formulário com as regras do illuminate/validation.
     *
     * Retorna array de erros ['campo' => 'mensagem'] ou [] se válido.
     * Mensagens em pt-BR por padrão.
     *
     * Uso recomendado — rules no método da classe (disponível em qualquer action):
     *
     *   protected function rules(): array {
     *       return [
     *           'nome'  => 'required|string|max:255',
     *           'email' => 'required|email',
     *       ];
     *   }
     *
     *   public function salvar(): MadResponse {
     *       $errors = $this->form->validate($this->rules());
     *       if ($errors) {
     *           $response = new MadResponse();
     *           foreach ($errors as $field => $msg) {
     *               $response->fieldError($field, $msg);
     *           }
     *           return $response->merge(MadToast::warning('Corrija os erros.'));
     *       }
     *   }
     *
     * @param array $rules    Regras illuminate (ex: ['nome' => 'required|string|max:255'])
     * @param array $messages Mensagens customizadas por regra (opcional)
     * @param array $attrs    Nomes amigáveis dos atributos (opcional)
     * @return array          ['campo' => 'primeira mensagem'] ou [] se válido
     */
    /**
     * Valida os campos do formulário.
     *
     * As chaves das rules podem conter o label do campo após '|':
     *   'nome|Nome do Produto' => 'required|string|max:255'
     *
     * O label é extraído automaticamente e usado nas mensagens de erro.
     * Se $attrs for informado explicitamente, tem prioridade.
     *
     * @throws MadValidationException se houver erros de validação
     */
    public function validate(array $rules, array $messages = [], array $attrs = []): static
    {
        // Extrai labels de chaves no formato 'campo|Label'
        $parsedRules = [];
        foreach ($rules as $key => $rule) {
            if (str_contains($key, '|') && !isset($attrs[$key])) {
                [$field, $label] = explode('|', $key, 2);
                $parsedRules[$field] = $rule;
                if (!isset($attrs[$field])) {
                    $attrs[$field] = $label;
                }
            } else {
                $parsedRules[$key] = $rule;
            }
        }

        // "Visível para" (fórum #346): a regra de um campo que o usuário não vê
        // não vale (um `required` escondido não pode travar o Salvar).
        foreach (array_keys($parsedRules) as $field) {
            if ($this->isDenied((string) $field)) {
                unset($parsedRules[$field]);
            }
        }

        // Campo com regra é campo que o código da tela conhece (a confirmação
        // da senha, o aceite): não é valor perdido quando não é coluna.
        foreach ($parsedRules as $field => $_) {
            $this->_usedNow[(string) $field] = true;
        }

        $attrs = $this->_fieldLabels($attrs);

        $this->_fitMasksToRules($parsedRules);

        // A validação confere o que vai ser gravado: a conta de data refeita (fórum #440).
        $this->_applyDateFormulas();

        // A regra `date`/`after:` lê com strtotime: "21/10/2026" é recusada e
        // "05/11/2026" vira 11 de maio. Valida o que o save() grava (fw#463).
        [$data, $parsedRules] = $this->_reconcileUploadRules($this->_withCsvLists($this->_withDbDates($this->_withoutMask($this->fields)), $parsedRules), $parsedRules);

        $this->_offScreenRequired = null;
        $offScreen = $this->_offScreenRequiredRules($parsedRules, $data);
        if ($offScreen !== []) {
            $this->_offScreenRequired = [
                'rules'    => $offScreen,
                'messages' => $messages,
                'attrs'    => $attrs,
                'fields'   => array_keys($parsedRules),
                'known'    => $this->_knownFieldNames($data),
            ];
            $parsedRules = array_diff_key($parsedRules, $offScreen);
        }

        $errors = MadValidator::validate($data, $parsedRules, $messages, $attrs);

        // `:min`/`:max` do campo numérico (fw#528): o <form> é `novalidate` e o
        // atributo do HTML não recusava nada — "% de repasse" com max 100
        // gravava 150, e qualquer requisição forjada passava.
        $range = $this->_declaredRangeErrors($data, $parsedRules, $attrs, $errors);
        $errors += $range;

        // Placa (fórum #231): a máscara do navegador formata, mas o servidor
        // gravava qualquer coisa — a placa pela metade ("ABC-12") e o que uma
        // requisição forjada mandasse.
        $errors += $this->_declaredPlateErrors($data, $attrs, $errors);

        // "Validar documento" (fórum #341): CPF/CNPJ com dígito verificador
        // errado ou sequência repetida não grava. Só nos campos que ligaram a
        // opção; vazio passa (quem exige é o `required`).
        [$docErrors, $docFields] = $this->_declaredDocumentErrors($data, $errors);
        $errors += $docErrors;

        // Escolha do navegador fora da lista do campo (fw#531): a tela que
        // valida e grava por conta própria também não segue com ela.
        $choices = $this->_browserChoiceErrors();
        $errors += $choices;

        // Arquivo que o navegador recusou e tirou do envio (fw#297): a tela que
        // valida e grava o arquivo à mão também não pode seguir para "salvo".
        $refused = MadUploadRules::refused($this->_drawnUploads());
        $errors += $refused;

        // Passou: a mensagem que um Salvar recusado deixou nesses campos sai da
        // tela (a resposta de quem passa não dizia nada, e o erro corrigido
        // ficava embaixo do campo até o próximo F5). Recusou: quem pinta e
        // limpa esses campos é o `asInline()` da própria recusa.
        foreach (array_keys($parsedRules) as $field) {
            if ($errors) {
                unset($this->_passedNow[(string) $field]);
            } else {
                $this->_passedNow[(string) $field] = true;
            }
        }

        if ($errors) {
            throw new MadValidationException(
                $errors,
                array_values(array_unique([...array_keys($parsedRules), ...array_map('strval', array_keys($refused)), ...array_map('strval', array_keys($choices)), ...array_map('strval', array_keys($range)), ...$docFields])),
                '',
                $this->_knownFieldNames($data),
            );
        }

        return $this;
    }

    /**
     * Campo com máscara sem `strip-mask` escrito (CNPJ, CEP, `mask=`): quando o
     * valor mascarado não cabe no `max:N` da regra e os dígitos cabem, o campo
     * passa a guardar os dígitos — é o que a coluna do tamanho deles espera.
     * Sem isto o CNPJ "11.222.333/0001-81" (18) recusava no `max:14` gerado da
     * coluna `varchar(14)` e o cadastro nunca salvava (fw#540). Coluna larga
     * (`max:18`) continua recebendo a máscara, como sempre.
     *
     * @param  array<string, mixed>  $rules
     */
    private function _fitMasksToRules(array $rules): void
    {
        foreach ((array) MadFormRegistry::fromRequest() as $name => $props) {
            $name  = (string) $name;
            $value = $this->fields[$name] ?? null;
            $props = is_array($props) ? \Mad\Support\MadMask::resolveBy($props, (array) $this->fields) : $props;
            if (!is_array($props) || empty($props['maskFit']) || ($props['mask'] ?? '') === ''
                || !is_string($value) || $value === '' || !isset($rules[$name])) {
                continue;
            }
            $rule = is_array($rules[$name]) ? implode('|', array_filter($rules[$name], 'is_string')) : (string) $rules[$name];
            if (!preg_match('/(?:^|\|)\s*max:(\d+)/', $rule, $m)) {
                continue;
            }
            $max    = (int) $m[1];
            $digits = \Mad\Support\MadMask::strip($value);
            if (mb_strlen($value) > $max && mb_strlen($digits) <= $max) {
                $this->fields[$name] = $digits;
            }
        }
    }

    /** Campos cujo `:min`/`:max` da tela vale ao salvar ({@see _declaredRangeErrors}). */
    private const DECLARED_RANGE_TYPES = ['number', 'numeric', 'money', 'spinner', 'range'];

    /**
     * Valor fora do `:min`/`:max` que o campo numérico (number, numeric,
     * money, spinner, range) declarou na tela. Regra de faixa escrita pelo
     * código (`min:`, `max:`, `between:`, `gt:`, `lt:`…) vence: o campo fica
     * com ela. Vazio passa (quem exige é o `required`).
     *
     * Spinner e range (fórum #325): os botões − e + param no limite, mas o
     * número digitado na caixa era gravado (máximo 10, digitar 50).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $rules
     * @param  array<string, string> $attrs
     * @param  array<string, mixed>  $errors  já recusados por outra regra
     * @return array<string, string>
     */
    private function _declaredRangeErrors(array $data, array $rules, array $attrs, array $errors): array
    {
        $out = [];
        foreach ((array) MadFormRegistry::fromRequest() as $name => $props) {
            $name = (string) $name;
            if (!is_array($props) || !in_array($props['type'] ?? '', self::DECLARED_RANGE_TYPES, true)
                || isset($errors[$name]) || !array_key_exists($name, $data)) {
                continue;
            }
            $rule = $rules[$name] ?? '';
            $rule = is_array($rule) ? implode('|', array_filter($rule, 'is_string')) : (string) $rule;
            if (preg_match('/(^|\|)\s*(min|max|between|gt|gte|lt|lte|size|digits_between):/', $rule)) {
                continue;
            }
            $value = self::_rangeNumber($data[$name]);
            if ($value === null) {
                continue;
            }
            $label = $attrs[$name] ?? (string) ($props['label'] ?? $name);
            $min   = self::_rangeNumber($props['min'] ?? '');
            $max   = self::_rangeNumber($props['max'] ?? '');
            if ($min !== null && $value < $min) {
                $out[$name] = (string) __('validation.min.numeric', ['attribute' => $label, 'min' => (string) $props['min']]);
            } elseif ($max !== null && $value > $max) {
                $out[$name] = (string) __('validation.max.numeric', ['attribute' => $label, 'max' => (string) $props['max']]);
            }
        }

        return $out;
    }

    /**
     * Valor fora do padrão da máscara de placa do campo (`placa`,
     * `placa_antiga`, `placa_mercosul`). Vazio passa (quem exige é o
     * `required`); campo já recusado por outra regra fica com a mensagem dela.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, string> $attrs
     * @param  array<string, mixed>  $errors  já recusados por outra regra
     * @return array<string, string>
     */
    private function _declaredPlateErrors(array $data, array $attrs, array $errors): array
    {
        $out = [];
        foreach ((array) MadFormRegistry::fromRequest() as $name => $props) {
            $name = (string) $name;
            $props = is_array($props) ? \Mad\Support\MadMask::resolveBy($props, $data) : $props;
            $mask = is_array($props) ? (string) ($props['mask'] ?? '') : '';
            if ($mask === '' || !\Mad\Support\MadMask::isPlate($mask) || isset($errors[$name])) {
                continue;
            }
            $value = $data[$name] ?? null;
            if (!is_string($value) || $value === '' || \Mad\Support\MadMask::plateMatches($value, $mask)) {
                continue;
            }
            $label      = $attrs[$name] ?? (string) ($props['label'] ?? $name);
            $out[$name] = mad_t((string) \Mad\Support\MadMask::plateMessageKey($mask), ['label' => $label]);
        }

        return $out;
    }

    /**
     * CPF/CNPJ inválido nos campos que ligaram "Validar documento"
     * (`validate-document`, fórum #341). A conta é a do framework
     * (MadDocument → SheetColumn::cpfCheckDigitsOk / MadCnpj::isValid).
     * Vazio passa (quem exige é o `required`); campo já recusado por outra
     * regra fica com a mensagem dela. A mensagem nunca leva o documento
     * digitado.
     *
     * @param  array<string, mixed> $data
     * @param  array<string, mixed> $errors  já recusados por outra regra
     * @return array{0: array<string, string>, 1: list<string>} erros e os campos conferidos
     */
    private function _declaredDocumentErrors(array $data, array $errors): array
    {
        $out     = [];
        $checked = [];
        foreach ((array) MadFormRegistry::fromRequest() as $name => $props) {
            $name = (string) $name;
            // `mask-by` (fórum #381): o tipo sai do valor do campo de controle enviado.
            $props = is_array($props) ? \Mad\Support\MadMask::resolveBy($props, $data) : $props;
            $kind = is_array($props) ? \Mad\Support\MadDocument::kind((string) ($props['validateDocument'] ?? '')) : '';
            if ($kind === '') {
                continue;
            }
            $checked[] = $name;
            $value = $data[$name] ?? null;
            if (isset($errors[$name]) || !is_string($value)) {
                continue;
            }
            // Fórum #402: campo escondido pela PRÓPRIA condição (`visible-when`)
            // não é conferido — "Tipo de pessoa: Jurídica" esconde o CPF e o
            // Salvar recusava um documento que a pessoa nem vê. A condição vem
            // do token cifrado e é avaliada com os valores ENVIADOS: requisição
            // forjada não esconde um campo que está à vista. Condição que o
            // servidor não sabe avaliar = campo à vista (confere, como antes).
            $when = is_array($props) ? (string) ($props['visibleWhen'] ?? '') : '';
            // `{combo->campo}` na condição (fórum #478): o campo do registro
            // escolhido, lido do banco com o filtro do combo — nunca o que o
            // navegador mandar com esse nome.
            $rel = $when !== '' && is_array($props['whenCombos'] ?? null)
                ? ComboFieldRef::whenValues($when, $data, $props['whenCombos']) : [];
            if ($when !== '' && WhenCondition::evaluate($when, $data, $rel) === false) {
                continue;
            }
            $key = \Mad\Support\MadDocument::problem($value, $kind);
            if ($key !== null) {
                $out[$name] = mad_t($key);
            }
        }

        return [$out, $checked];
    }

    /** "150", "150.5", "1.500,25" → número; vazio ou texto → null. */
    private static function _rangeNumber(mixed $v): ?float
    {
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $v = trim((string) (is_scalar($v) ? $v : ''));
        if ($v === '') {
            return null;
        }
        if (!is_numeric($v) && str_contains($v, ',')) {
            $v = str_replace(['.', ','], ['', '.'], $v);
        }

        return is_numeric($v) ? (float) $v : null;
    }

    /**
     * Regras com `required` de campo que a TELA não tem (fora do schema do
     * render e sem valor no formulário) — fw#373.
     *
     * O `Model::rules()` gerado exige `required` em toda coluna NOT NULL,
     * inclusive a que tem DEFAULT no banco e a tela não mostra. O formulário
     * não manda esse campo, então o `required` reprovava SEMPRE e o Salvar
     * nunca gravava. Essas regras saem do `validate()` e o `save()` as confere
     * com o registro: passa quando o banco preenche (DEFAULT) ou o registro já
     * tem o valor. Sem o schema da tela (caller antigo) nada muda.
     *
     * @param  array<string,mixed>  $rules
     * @param  array<string,mixed>  $data
     * @return array<string,mixed>
     */
    private function _offScreenRequiredRules(array $rules, array $data): array
    {
        $schema = MadFormRegistry::fromRequest();
        if (!is_array($schema) || $schema === []) {
            return [];
        }

        $out = [];
        foreach ($rules as $field => $rule) {
            $field = (string) $field;
            if (isset($schema[$field]) || array_key_exists($field, $data)
                || str_contains($field, '.') || str_contains($field, '*')) {
                continue;
            }
            $parts = is_string($rule) ? explode('|', $rule) : (is_array($rule) ? $rule : [$rule]);
            foreach ($parts as $part) {
                if (is_string($part) && strtolower(trim($part)) === 'required') {
                    $out[$field] = $rule;
                    break;
                }
            }
        }

        return $out;
    }

    /**
     * Confere, com o registro que vai ser gravado, o `required` dos campos que
     * a tela não tem ({@see _offScreenRequiredRules()}). Passa quando o
     * registro já tem o valor (edição, ou o código pôs antes de gravar) ou
     * quando a coluna tem DEFAULT no banco; senão recusa com a mesma mensagem
     * que o `validate()` daria.
     *
     * @throws MadValidationException
     */
    private function _checkOffScreenRequired(object $record): void
    {
        $pending = $this->_offScreenRequired;
        $this->_offScreenRequired = null;
        if ($pending === null) {
            return;
        }

        $data = [];
        foreach (array_keys($pending['rules']) as $field) {
            $value = $record instanceof \Illuminate\Database\Eloquent\Model
                ? ($record->getAttributes()[$field] ?? null)
                : ($record->$field ?? null);
            if ($value !== null && $value !== '') {
                $data[$field] = $value;
                continue;
            }
            if ($record instanceof \Illuminate\Database\Eloquent\Model && !$record->exists
                && $this->_columnHasDefault($record, $field)) {
                unset($pending['rules'][$field]);
            }
        }

        $errors = $pending['rules'] === []
            ? []
            : MadValidator::validate($data, $pending['rules'], $pending['messages'], $pending['attrs']);
        if ($errors) {
            throw new MadValidationException($errors, $pending['fields'], '', $pending['known']);
        }
    }

    /** A coluna tem DEFAULT no banco (o INSERT sem ela não fica vazio)? */
    private function _columnHasDefault(\Illuminate\Database\Eloquent\Model $record, string $field): bool
    {
        try {
            foreach ($record->getConnection()->getSchemaBuilder()->getColumns($record->getTable()) as $column) {
                if (strcasecmp((string) ($column['name'] ?? ''), $field) !== 0) {
                    continue;
                }
                $default = $column['default'] ?? null;

                return $default !== null && strtoupper(trim((string) $default)) !== 'NULL';
            }
        } catch (\Throwable) {
            // sem schema: na dúvida, o required continua valendo
        }

        return false;
    }

    /**
     * Campos que o FORMULÁRIO realmente tem — schema registrado no render
     * (MadFormRegistry) unido às chaves postadas.
     *
     * Serve pro MadValidationException detectar erro ÓRFÃO: rule sobre um campo
     * que a tela não renderiza (típico de `Model::rules()` cobrindo coluna
     * NOT NULL que o form não expõe — `unit_id`/`tenant_id`, coluna nova depois
     * do CRUD gerado). O `fieldError()` mira `[data-field-error="campo"]`; sem
     * o campo na tela o seletor não casa e a mensagem some — sobrava só
     * "Corrija os erros antes de continuar." e nenhum campo marcado.
     *
     * União (schema ∪ POST) de propósito: campo que não posta (checkbox
     * desmarcado) está no schema; campo injetado por `set()` fora do schema
     * está no POST. Órfão = ausente nos DOIS.
     *
     * @param  array<string,mixed>  $data  payload validado
     * @return array<int,string>
     */
    private function _knownFieldNames(array $data): array
    {
        $schema = MadFormRegistry::fromRequest();
        $names = is_array($schema) ? array_keys($schema) : [];

        return array_values(array_unique(array_merge($names, array_keys($data))));
    }

    /**
     * Campos com `strip-mask` sem a máscara — o valor que o save grava. A
     * validação confere ESTE valor: `max:11` da coluna do CPF não pode reprovar
     * o '123.456.789-01' digitado, e `unique` tem que comparar com as linhas
     * gravadas sem pontuação.
     *
     * @param  array<string,mixed>  $fields
     * @return array<string,mixed>
     */
    private function _withoutMask(array $fields): array
    {
        $schema = MadFormRegistry::fromRequest();
        foreach (is_array($schema) ? $schema : [] as $name => $props) {
            if (array_key_exists($name, $fields) && is_array($props)) {
                $fields[$name] = MadFormRegistry::stripMaskValue($fields[$name], $props, $fields);
            }
        }

        return $fields;
    }

    /**
     * Rótulo de cada campo para as mensagens de erro ("O campo CPF…", não
     * "O campo cpf…"). Precedência, da mais forte:
     *   1. `$attrs` explícito / chave `'campo|Rótulo'` da rule;
     *   2. `mad_labels` — o texto do `<label>` que o MadWire coleta na tela;
     *   3. `label` que o campo registrou no schema do form (servidor).
     *
     * O 3º é o que faltava: sem ele, qualquer POST sem `mad_labels` (JS antigo,
     * chamada manual) caía no nome da coluna. E antes um único `'campo|Rótulo'`
     * nas rules descartava o `mad_labels` INTEIRO — os outros campos voltavam ao
     * nome cru. Agora as três fontes se somam.
     *
     * @param  array<string,string>  $attrs
     * @return array<string,string>
     */
    private function _fieldLabels(array $attrs = []): array
    {
        $posted = $_POST['mad_labels'] ?? [];
        $labels = $attrs + (is_array($posted) ? $posted : []);

        $schema = MadFormRegistry::fromRequest();
        foreach (is_array($schema) ? $schema : [] as $name => $props) {
            $label = trim((string) ($props['label'] ?? ''));
            if ($label !== '' && !isset($labels[$name])) {
                $labels[$name] = $label;
            }
        }

        return $labels;
    }

    /**
     * Obtém um campo individual — data e hora no mesmo formato de
     * `getData()->campo`, o do banco.
     *
     * `<mad-date-field>`/`<mad-datetime-field>` postam o texto digitado
     * ("24/09/2026"). `getData()` sempre o entregou no formato do banco
     * ("2026-09-24", conforme o `database-mask` do campo); `get()` devolvia
     * o texto cru. O mesmo `get('data')` voltava em dois formatos: o do banco
     * ao abrir o registro (`fill`) ou depois de um `set()`, o de exibição
     * depois de qualquer ação da tela — e `new DateTime($this->form->get('data'))`
     * quebrava com dia acima de 12 e trocava dia e mês nos demais (o PHP lê
     * n/n/n como mês/dia/ano), sem erro.
     *
     * Só o formato muda, e só em campo de data/hora do formulário postado:
     * vazio continua vazio, os outros tipos continuam como chegaram (número
     * já vem sem máscara) e o `$value` que a ação `mad:change` do próprio
     * campo recebe continua como digitado. Valor já no formato do banco
     * passa igual.
     */
    public function get(string $field, mixed $default = null): mixed
    {
        $this->_usedNow[$field] = true;
        $this->_verifyBrowserChoices($field);
        // Valor da sessão (fórum #468): o código que grava com get() também
        // lê o valor decidido no servidor, não o que o navegador mandou.
        $this->_applySessionFills();
        // Campo do mestre ligado por relação (`peca->estoque_atual`) num registro
        // que já existe: o valor vem da relação (só exibição; o Salvar não grava,
        // ver _isRelationPathField). Fórum #291 r4.
        if (!isset($this->fields[$field]) && str_contains($field, '->')
            && $this->_sourceRecord instanceof \Illuminate\Database\Eloquent\Model) {
            $relValue = MadRecordPath::resolve($this->_sourceRecord, $field);
            if ($relValue !== '') {
                return $relValue;
            }
        }
        $value = $this->fields[$field] ?? $default;
        if (is_string($value) && isset($this->fields[$field]) && MadFormRegistry::isDisplayDate($value)
            && ($props = $this->_dateProps($field)) !== null) {
            return MadFormRegistry::transformField($value, $props);
        }

        return $value;
    }

    /**
     * Os valores de um campo de várias escolhas como LISTA, na ordem em que
     * vieram: `$this->form->getList('ordem_ids')` → `['1', '3', '2']`.
     *
     * Para a lista ordenável (`<mad-sort-list-field>` / `<mad-dbsort-list-field>`),
     * as caixas de marcar e as buscas de vários valores. O `get()` devolve o
     * valor como o navegador mandou (o texto JSON `'["1","3","2"]'`) e o
     * `getData()` o converte para a coluna (`"1,3,2"`); quem fazia `(array)
     * $this->form->get(...)` recebia um item só. Aceita os três formatos —
     * lista, JSON e texto separado por vírgula (ou pelo `separator` do campo).
     * Campo vazio ou ausente devolve `[]`.
     *
     * @return list<string>
     */
    public function getList(string $field): array
    {
        $this->_usedNow[$field] = true;
        $value = $this->fields[$field] ?? null;
        if (is_string($value) && str_starts_with(ltrim($value), '[')) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : $value;
        }
        if (is_string($value)) {
            $props = MadFormRegistry::requestFieldProps($field);
            $sep = is_array($props) && (string) ($props['separator'] ?? '') !== '' ? (string) $props['separator'] : ',';
            $value = explode($sep, $value);
        }
        if (!is_array($value)) {
            return ($value === null || $value === '' || is_bool($value)) ? [] : [(string) $value];
        }

        $out = [];
        foreach ($value as $item) {
            if (is_scalar($item) && ($item = trim((string) $item)) !== '') {
                $out[] = $item;
            }
        }

        return $out;
    }

    /**
     * A data de um campo, pronta para usar: `$this->form->date('dia')`.
     *
     * Entende o texto que a tela mostra ("11/10/2026", "11/10/2026 19:45") e o
     * formato do banco ("2026-10-11", "2026-10-11 19:45:00") — o campo guarda
     * um ou outro conforme o valor veio do usuário ou de `set()`/`fill()`.
     * Campo vazio, ausente ou com data que não existe devolve null.
     */
    public function date(string $field): ?\Illuminate\Support\Carbon
    {
        $this->_usedNow[$field] = true;

        return self::parseDate($this->fields[$field] ?? null);
    }

    /**
     * Lê uma data que pode estar no formato da tela ou no do banco, sem trocar
     * dia e mês (`Carbon::parse('11/10/2026')` lê 10 de novembro).
     *
     * Devolve um Carbon. Data sem hora ("02/11/2026", "2026-11-02") vira texto
     * só com o dia ("2026-11-02"), para juntar com uma hora:
     * `Carbon::parse(MadForm::parseDate($dia) . ' ' . $hora)`. Data e hora
     * completas: `->toDateTimeString()`.
     *
     * Serve para o valor que não passa por `get()`: a propriedade pública da
     * tela com o mesmo nome do campo e o `$value` que o `mad:change` do campo
     * recebe, que chegam como o usuário vê. Vazio, texto que não é data e dia
     * que não existe ("31/02/2026") devolvem null.
     */
    public static function parseDate(mixed $value): ?\Illuminate\Support\Carbon
    {
        if ($value instanceof \DateTimeInterface) {
            return \Illuminate\Support\Carbon::instance($value);
        }
        if (!is_string($value) || ($value = trim($value)) === '') {
            return null;
        }

        // Texto da tela na ordem do idioma: mês/dia em inglês (fw#586).
        $formats = ($value[2] ?? '') === '/'
            ? (\Mad\Support\DateMask::monthFirst() ? ['m/d/Y', 'm/d/Y H:i', 'm/d/Y H:i:s'] : ['d/m/Y', 'd/m/Y H:i', 'd/m/Y H:i:s'])
            : ['Y-m-d', 'Y-m-d H:i', 'Y-m-d H:i:s', 'Y-m-d\\TH:i', 'Y-m-d\\TH:i:s'];
        foreach ($formats as $format) {
            $date = \DateTime::createFromFormat('!' . $format, $value);
            // O PHP aceita 31/02 e devolve 03/03: só vale a data que volta igual.
            if ($date !== false && $date->format($format) === $value) {
                $carbon = \Illuminate\Support\Carbon::instance($date);

                // Data SEM hora (campo de data): como texto é o dia, "2026-11-02" —
                // `parseDate($dia) . ' ' . $hora` montava "2026-11-02 00:00:00 09:00"
                // e o Carbon lançava (fw#582). Hora posta depois (setTime) volta a
                // aparecer; format(), comparação e gravação no banco não mudam.
                return ! str_contains($format, 'H')
                    ? $carbon->settings(['toStringFormat' => self::_dayStringFormat()])
                    : $carbon;
            }
        }

        // Data e hora com fração de segundo ou fuso ("2026-10-11T19:45:00.000000Z",
        // o que um Model com cast de datetime entrega no toArray()).
        if (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', $value) === 1) {
            try {
                return \Illuminate\Support\Carbon::parse($value);
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    /**
     * Texto da data lida sem hora ({@see parseDate()}): o dia enquanto for
     * meia-noite, data e hora quando alguém pôs uma hora (`setTime(9, 30)`).
     * Fica no objeto e não entra no serialize() do Carbon.
     */
    private static function _dayStringFormat(): \Closure
    {
        return static fn (\Carbon\CarbonInterface $d): string => $d->format('H:i:s.u') === '00:00:00.000000'
            ? $d->format('Y-m-d')
            : $d->format('Y-m-d H:i:s');
    }

    /**
     * Define um campo individual.
     *
     * Convencao: nome terminado em `[]` indica campo de field-list — gera op
     * `fl_val` que sera roteada pela JS para a row de origem do change event
     * (via `el.closest('.mad-fl-row')`). So funciona dentro de actions
     * disparadas por `data-mad-fl-change` (onChange de coluna do field-list).
     *
     *   // Form principal
     *   $this->form->set('nome', 'Joao');
     *
     *   // Field-list (no onChange de coluna — patcha row de origem)
     *   public function onChangeProduto($value): void
     *   {
     *       $p = new Produto($value);
     *       $this->form->set('valor[]', $p->preco);
     *       $this->form->set('unidade[]', $p->unidade);
     *   }
     */
    public function set(string $field, mixed $value): void
    {
        if (str_ends_with($field, '[]')) {
            $this->_pendingFlOps[] = [
                'op'      => 'fl_val',
                'target'  => substr($field, 0, -2),
                'content' => (string) $value,
            ];
            return;
        }
        $this->fields[$field] = $value;
        $this->_dataCache = null;
        $this->_dropBrowserChoice($field);

        // Valor atribuído pelo código: é gravado, mesmo igual ao que veio do
        // registro e mesmo sem campo na tela (ver _untouchedLoaded). Menos o
        // campo do editor de um detail-form em escopo: ele é da linha, e um
        // homônimo do registro principal não foi tocado.
        if ($this->_detailScope === null || !array_key_exists($field, $this->_detailScopeInput)) {
            unset($this->_known[self::LOADED]['k'][$field]);
            $this->_assignedNow[$field] = true;
        }
    }

    /**
     * Substitui todas as rows de um field-list (sem re-render do componente).
     *
     * Equivalente a `FieldListColumn::setRows()` mas via auto-bind do MadForm.
     * Aceita array de stdClass / models Eloquent / arrays — normaliza e injeta `__id`
     * para estabilidade do `:key` no Alpine x-for.
     *
     *   public function onCarregarParcelas(): void
     *   {
     *       $rows = Parcela::where('pedido_id', '=', $this->pedidoId)->get();
     *       $this->form->setRows('parcelas', $rows);
     *   }
     *
     * @param string $name Nome do field-list (atributo `name` do componente)
     * @param array  $rows Rows a definir
     */
    public function setRows(string $name, array $rows): void
    {
        $rows = FieldListColumn::normalizeRows($rows);
        // O valor do campo também: no `mount()` não há resposta do MadWire para
        // levar a op, e a lista abria com 0 linhas (fw#547). Lista não vira op
        // `val` no diff do estado, então numa ação só a op abaixo redesenha.
        $this->set($name, $rows);
        $this->_pendingFlOps[] = [
            'op'     => 'fl_rows',
            'target' => $name,
            'rows'   => $rows,
        ];
    }

    /**
     * Carrega options de um campo via model Eloquent (atalho de ModelOptionsLoader).
     * Funciona tanto para form principal quanto para field-list (`nome[]`).
     *
     * Form principal — emite op `reload_combo` via `setItems`:
     *   $this->form->loadOptionsFromModel('cidade_id', 'Cidade');
     *
     * Field-list (no onChange) — emite op `fl_combo` na row de origem:
     *   $this->form->loadOptionsFromModel('produto_id[]', 'Produto');
     *
     * @param string          $field    Nome do campo (com `[]` para field-list)
     * @param string          $model    Classe do model Eloquent (a conexão vem do model)
     * @param string          $key      Campo PK
     * @param string          $display  Campo de exibicao
     * @param string|null     $orderBy  Ordenacao (null = display)
     */
    public function loadOptionsFromModel(
        string      $field,
        string      $model,
        string      $key      = 'id',
        string      $display  = 'nome',
        ?string     $orderBy  = null
    ): void {
        $items = \Mad\Form\ModelOptionsLoader::items(
            $model, $key, $display, $orderBy
        );

        $this->setItems($field, $items);
    }

    /**
     * Define as options de um campo de coleção (combo, radio, checkbox-group,
     * multi-entry, sort-list, checklist) e opcionalmente pré-seleciona valor(es).
     *
     * Ao alterar o bucket `items`, o MadComponentHandler detecta o diff no
     * auto-bind e emite a op `reload_*` correta baseada no tipo do campo
     * registrado no MadFormRegistry durante o render.
     *
     *   // Combo
     *   $this->form->setItems('unit_id', ['1' => 'Matriz', '2' => 'Filial'], '1');
     *
     *   // Checkbox group (seleção múltipla)
     *   $this->form->setItems('perms', ['read' => 'Ler', 'write' => 'Escrever'], ['read']);
     *
     *   // Combo com placeholder
     *   $this->form->setItems('cidade_id', $cidades, null, '— Selecione —');
     *
     * Checklist e campos de várias escolhas: sem o terceiro parâmetro, só a
     * lista troca, e continua marcado o que a pessoa marcou, pela CHAVE
     * do item. Quando a mesma chave passa a ser outro item (a posição da linha,
     * uma lista montada na hora), diga as marcas novas, ou `[]` para a lista
     * chegar sem nenhuma:
     *
     *   $this->form->setItems('linhas', $linhasDoArquivo, []);
     *
     * @param string              $field       Nome do campo
     * @param array               $items       Mapa [value => label]
     * @param string|array|null   $selected    Valor(es) a pré-selecionar (`[]` = nenhum)
     * @param string|null         $placeholder Texto da option vazia (apenas combo)
     */
    public function setItems(string $field, array $items, string|array|null $selected = null, ?string $placeholder = null): void
    {
        // Campo de field-list: nome termina com []
        if (str_ends_with($field, '[]')) {
            $cleanName = substr($field, 0, -2);
            $this->_pendingFlOps[] = [
                'op'      => 'fl_combo',
                'target'  => $cleanName,
                // Combo do field-list: lista de objetos [['value' => …, 'label' => …]]
                // vira mapa (\Mad\Support\MadItems) — o JS lê chave => texto.
                'options' => \Mad\Support\MadItems::normalize($items),
            ];
            return;
        }

        $this->items[$field] = $items;
        // Seleção múltipla com a lista que a tela oferece: a marca nova passa a
        // ser conferida nas opções novas.
        $this->_offeredChanged($field, $items);

        if ($placeholder !== null) {
            $this->placeholders[$field] = $placeholder;
        }

        if ($selected !== null) {
            $this->fields[$field] = $selected;
            $this->_choiceSetNow[$field] = true;
            $this->_dataCache = null;
        }
    }

    /**
     * Esconde um elemento no DOM.
     *
     *   $this->form->hide('nome');                  // campo (default)
     *   $this->form->hide('btn_aprovar');           // <mad-btn> pelo name ou, sem ele, pelo id
     *   $this->form->hide('aba_extras', 'tab');     // tab inteira (botão + panel)
     *   $this->form->hide($rowId,       'row');     // linha de detail-form/field-list
     *
     * Ao mudar o bucket `hidden`, o MadComponentHandler emite op `mad_hide`
     * com o seletor correto baseado no scope. O scope `field` (default) também
     * acerta o botão homônimo; `'btn'` acerta só o botão.
     *
     * @param string $name  Nome do campo, tab, botão ou ID da row
     * @param string $scope 'field' | 'btn' | 'tab' | 'row'
     */
    public function hide(string $name, string $scope = 'field'): void
    {
        $this->hidden[$name] = $scope;
    }

    /**
     * Inverso de hide(). O scope é necessário apenas por simetria — o nome é
     * suficiente para localizar a entrada no bucket, mas passamos scope
     * também para manter a API consistente.
     */
    public function show(string $name, string $scope = 'field'): void
    {
        unset($this->hidden[$name]);
    }

    /**
     * Marca um campo como read-only. Diferente de disabled: o valor continua
     * sendo enviado no POST.
     *
     *   $this->form->readonly('email');
     *
     * Aplicado:
     * - <input>/<textarea>: atributo `readonly` nativo
     * - <select> + MAD Select: classe `.mad-readonly-select` + `_madSelect.lock()`
     * - checkbox/radio/switch: classe `.mad-readonly` (pointer-events:none)
     */
    public function readonly(string $name): void
    {
        $this->readonly[$name] = true;
    }

    /** Inverso de readonly(). */
    public function editable(string $name): void
    {
        unset($this->readonly[$name]);
    }

    /**
     * Mostra o formulário inteiro em leitura: rótulo e valor no lugar dos
     * controles — sem "Selecione..." vazio nem toggle desligado — para quem só
     * pode ler o registro (fw#498). Vale no próximo desenho da tela.
     *
     *   $this->form->readMode();           // todos os campos, "—" no vazio
     *   $this->form->readMode('filled');   // só os preenchidos
     *   $this->form->readMode(false);      // volta à edição
     *
     * O valor de cada campo segue no formulário (hidden): a ação da tela que lê
     * getData() recebe o mesmo de antes.
     */
    public function readMode(bool|string $mode = true): void
    {
        $this->readMode = ReadMode::normalize($mode);
    }

    /**
     * Desabilita um botão (aplica atributo `disabled` no `<button data-mad-btn="X">`).
     * Bloqueia clique e o hover-efeito. Use para botões de ação como "Salvar",
     * "Aprovar", etc, quando o registro está em estado que não permite a ação.
     * O botão é achado pelo `name` do `<mad-btn>` ou, sem ele, pelo `id` (o
     * campo **ID** do painel do Studio).
     *
     *   $this->form->disable('btn_salvar');
     */
    public function disable(string $name): void
    {
        $this->disabled[$name] = true;
    }

    /** Inverso de disable(). */
    public function enable(string $name): void
    {
        unset($this->disabled[$name]);
    }

    /**
     * Põe o cursor num campo, pelo `name`. Funciona na abertura da tela
     * (mount()/onEdit()) e dentro de uma ação.
     *
     *   public function mount(array $params = []): void
     *   {
     *       $this->form = new MadForm('form');
     *       $this->form->focus('nome');           // tela nova
     *       if (! empty($params['id'])) {
     *           $this->onEdit($params['id']);
     *       }
     *   }
     *
     *   public function onEdit(int|string $id): void
     *   {
     *       // ...
     *       $this->form->focus('cpf');            // edição
     *   }
     *
     * Só um campo tem o cursor: vale a última chamada.
     */
    public function focus(string $name): void
    {
        $this->_pendingFocus = $name;
    }

    /**
     * Registra o campo marcado com `autofocus` no Blade (chamado no render,
     * pelo próprio campo). Com mais de um campo marcado vale o primeiro.
     */
    public function autofocus(string $name): void
    {
        $this->_autofocus ??= $name;
    }

    /**
     * Retira o foco da abertura da tela (null = nenhum): o `focus()` do código
     * ou, na falta dele, o campo com `autofocus` no Blade. Usado pelo
     * MadComponent, onde não há resposta de ação para carregar o op.
     */
    public function pullPendingFocus(): ?string
    {
        $name = $this->_pendingFocus ?? $this->_autofocus;
        $this->_pendingFocus = $this->_autofocus = null;

        return $name;
    }

    /**
     * Retorna referência a um detail-form registrado no MadFormRegistry.
     *
     * O detail-form se auto-registra ao renderizar (via detail-form.blade.php).
     * O objeto retornado permite validar, computar evaluates e responder.
     *
     * Uso:
     *   $df = $this->form->getDetailForm('itens');
     *   return $df->processRow($rowData, $editIndex);
     *
     *   // Com rules customizadas:
     *   $df = $this->form->getDetailForm('itens')
     *       ->rules(['ingrediente' => 'required', 'quantidade' => 'required|numeric']);
     *   return $df->processRow($rowData, $editIndex);
     *
     * @param string $name Nome do detail-form (atributo name="" do <mad-detail-form>)
     */
    public function getDetailForm(string $name): MadDetailFormRef
    {
        $registered = MadFormRegistry::getDetailForm($name);

        return new MadDetailFormRef(
            $name,
            $registered['columns'] ?? [],
            $registered['model']   ?? ''
        );
    }

    /**
     * Retorna as rows de um field-list a partir do POST.
     *
     * Os campos são descobertos automaticamente via MadFormRegistry
     * (registrados pelo template field-list.blade.php no render).
     *
     * Uso:
     *   $rows = $this->form->getFieldList('acoes');
     *   // [['act_name' => 'Editar', 'act_method' => 'onEdit'], ...]
     *
     * @param string $name Nome do field-list (atributo name="" do <mad-field-list>)
     * @return array Rows não-vazias: [['campo1' => val, 'campo2' => val], ...]
     */
    public function getFieldList(string $name): array
    {
        $data = $this->fields[$name] ?? [];
        if (!is_array($data)) {
            return [];
        }

        // Filtra rows vazias
        $rows = array_values(array_filter($data, function ($row) {
            if (!is_array($row)) return false;
            foreach ($row as $val) {
                // Lista de itens da linha (fw#251): a linha a leva como lista.
                if (is_array($val)) {
                    if ($val !== []) return true;
                    continue;
                }
                if (trim((string) $val) !== '') return true;
            }
            return false;
        }));

        // force-case / strip-mask declarados na coluna. Aplicado AQUI porque
        // este é o ponto por onde passam tanto o _autoSaveDetails() quanto o
        // código do usuário — aplicar só no getData() deixaria o auto-save
        // gravando o valor mascarado. As fórmulas da linha com `{combo->campo}`
        // vêm antes, com os valores ainda como a tela os mostra (fórum #440).
        return MadFormRegistry::transformFieldListRows($name, $this->_rowsWithFormulas($name, $rows));
    }

    /**
     * Fórum #440 — fórmula de campo do editor do `<mad-detail-form>` que lê
     * `{combo->campo}` (o campo do registro escolhido num combo da linha),
     * refeita no SERVIDOR em cada linha, como o formulário principal faz
     * ({@see _applyDateFormulas()}): o calculado (`compute`) é refeito sempre;
     * o "Preencher valor quando" entra no campo da linha que chegou VAZIO, com
     * a regra valendo. A fórmula vem do estado cifrado da tela; os valores
     * são os da linha (e, para o que a linha não tem, os do formulário
     * principal), lidos como dado. Expressão que o servidor não avalia fica
     * com o valor enviado. Detalhe sem essas fórmulas: as linhas passam iguais.
     *
     * @param array<int|string, mixed> $rows
     * @return array<int|string, mixed>
     */
    private function _rowsWithFormulas(string $name, array $rows): array
    {
        // Valor da sessão nas linhas (fórum #468): antes das contas, que leem a linha.
        $rows = $this->_rowsWithSessionFills($name, $rows);
        $cfg = MadFormRegistry::detailFormulas($name);
        $targets = is_array($cfg['t'] ?? null) ? $cfg['t'] : [];
        if ($targets === [] || $rows === []) {
            return $rows;
        }
        $combos = is_array($cfg['c'] ?? null) ? $cfg['c'] : [];
        $masks = is_array($cfg['m'] ?? null) ? $cfg['m'] : [];
        $outer = array_filter($this->fields, static fn ($v) => is_scalar($v) || $v === null);

        foreach ($rows as $i => $row) {
            if (!is_array($row)) {
                continue;
            }
            $values = $row + $outer;
            foreach ($targets as $field => $props) {
                $field = (string) $field;
                if (!is_array($props) || !is_array($props['formula'] ?? null) || !array_key_exists($field, $row)
                    || !(is_scalar($row[$field]) || $row[$field] === null)) {
                    continue;
                }
                $cur = (string) ($row[$field] ?? '');
                $f = $props['formula'];
                if (isset($f['compute'])) {
                    $expr = (string) $f['compute'];
                    $r = DateFormula::evaluate($expr, $values + ComboFieldRef::valuesFor($expr, $values, $combos), $masks, true);
                    $posted = $r === null ? null : DateFormula::posted($r, $props, false);
                } elseif (isset($f['fillWhen'], $f['fillValue'])) {
                    if (trim($cur) !== '' || WhenCondition::evaluate((string) $f['fillWhen'], $values) !== true) {
                        continue;
                    }
                    $expr = (string) $f['fillValue'];
                    $r = DateFormula::evaluate($expr, $values + ComboFieldRef::valuesFor($expr, $values, $combos), $masks);
                    $posted = $r === null ? null : DateFormula::posted($r, $props, true);
                } else {
                    continue;
                }
                if ($posted === null || $posted === $cur) {
                    continue;
                }
                $rows[$i][$field] = $posted;
                $values[$field] = $posted;
            }
        }

        return $rows;
    }

    // ── Detail auto-save/load hooks ─────────────────────────────────────────

    /**
     * Registra um hook pre-store para cada linha de um detail (field-list ou detail-form).
     * Equivalente ao parâmetro $each do saveDetailItems().
     *
     * O callable recebe:
     *   $detalhe  — instância do model filho, já populada com os dados do form
     *   $mestre   — o model pai (já com ID)
     *   $formRow  — array cru vindo do formulário (para acessar valores não mapeados)
     *
     * @param string   $name Nome do field-list ou detail-form
     * @param callable $fn   fn($detalhe, $mestre, $formRow): void
     */
    public function onSaveDetail(string $name, callable $fn): static
    {
        $this->_detailSaveHooks[$name] = $fn;
        return $this;
    }

    /**
     * Registra um hook de transform para auto-load de um detail (field-list ou detail-form).
     * Equivalente ao parâmetro $transform do loadDetailRows().
     *
     * O callable recebe:
     *   $detalhe — o model filho carregado do banco
     *   $mestre  — o model pai
     *
     * Deve retornar array de campos extras para injetar na row.
     *
     * @param string   $name Nome do field-list ou detail-form
     * @param callable $fn   fn($detalhe, $mestre): array
     */
    public function onLoadDetail(string $name, callable $fn): static
    {
        $this->_detailLoadHooks[$name] = $fn;
        return $this;
    }

    /**
     * (Detail sempre carregado por foreign-key — sem filtro extra.)
     */

    /**
     * Retorna o record original passado a fill().
     * Usado pelos Blade templates para auto-load de details no render.
     */
    public function getSourceRecord(): ?object
    {
        return $this->_sourceRecord;
    }

    /**
     * Retorna o hook de load registrado para um detail, ou null.
     */
    public function getLoadDetailHook(string $name): ?callable
    {
        return $this->_detailLoadHooks[$name] ?? null;
    }

    /**
     * Auto-carrega rows de um detail (field-list ou detail-form) a partir do banco.
     * Chamado pelos Blade templates no render quando model+fk estão definidos e rows estão vazias.
     *
     * @param string $name       Nome do field-list/detail-form
     * @param string $model      Classe do model Eloquent do filho
     * @param string $foreignKey Coluna FK no model filho
     * @param string $database   Conexão do banco (vazio = MAIN_DATABASE)
     * @param array<string,string> $renderFields  [field => pattern] das colunas
     *        cujo `field` é um caminho de relacionamento (`{cidade->estado->pais->nome}`).
     *        Elas NÃO existem no toArray() da linha: o detail monta as linhas a
     *        partir do model filho, e uma chain só resolve percorrendo as relações
     *        do registro. Sem isso a célula vinha VAZIA (o grid/data-table já
     *        resolvia; o detail-form/field-list, não).
     * @return array             Rows normalizadas, ou [] se não conseguiu carregar
     */
    public function autoLoadDetailRows(
        string $name,
        string $model,
        string $foreignKey,
        string $database = '',
        array  $renderFields = []
    ): array {
        $sourceRecord = $this->_sourceRecord;
        if (!$sourceRecord) {
            return [];
        }
        $this->_drawing($name);

        // O registro que preencheu a tela pode ser de outro cadastro.
        if ($sourceRecord instanceof \Illuminate\Database\Eloquent\Model && ($rowModel = $this->_rowModel($model)) !== null) {
            [$sourceRecord, , $emptied] = $this->_rowsParent($name, $rowModel, $foreignKey);
            if ($sourceRecord === null) {
                // Em branco: o Salvar não tira do banco as linhas que a tela mostrava antes.
                unset($this->_known[$name]);
            }
            if ($sourceRecord === null || $emptied) {
                return [];
            }
        }

        $pk       = method_exists($sourceRecord, 'getKeyName') ? $sourceRecord->getKeyName() : 'id';
        $parentId = $sourceRecord->$pk ?? null;
        if (!$parentId) {
            return [];
        }

        $db = $database ?: (defined('MAIN_DATABASE') ? MAIN_DATABASE : 'business');

        try {
            // Detalhe por FK, builder-native.
            $cls   = \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
            $q     = $cls::query()->where($foreignKey, '=', $parentId);
            // Ordena pela CHAVE do model: 'id' fixo era "unknown column" numa
            // tabela filha cuja PK tem nome proprio, e o erro derrubava o
            // carregamento inteiro do detalhe (detailLoadFailed).
            $order = (new $cls())->getKeyName();

            $objects  = $this->_readDetailRows($q, new $cls());
            $loadHook = $this->_detailLoadHooks[$name] ?? null;
            $rows     = [];
            $keys     = [];
            $read     = [];   // chave => atributos como estão no banco (ver noteDetailColumns)

            foreach ($objects as $obj) {
                $row = method_exists($obj, 'toArray') ? \Mad\Security\RecordOutput::toArray($obj) : (array) $obj;
                // A chave vem do REGISTRO, não da linha: um Model com a chave em
                // `$hidden` não a tem no toArray(), e a linha continua sendo dele.
                $rowKey = method_exists($obj, 'getKey') ? $obj->getKey() : ($row[$order] ?? null);
                $keys[] = $rowKey;
                if ($rowKey !== null && $rowKey !== '' && $obj instanceof \Illuminate\Database\Eloquent\Model) {
                    $read[$rowKey] = $obj->attributesToArray();
                }
                // Chains de relacionamento ANTES do hook — o hook continua podendo
                // sobrescrever o valor resolvido, como já fazia com as colunas reais.
                foreach ($renderFields as $field => $pattern) {
                    try {
                        $row[$field] = \Mad\Grid\GridRenderHelpers::resolveTemplate($pattern, $obj, $row);
                    } catch (\Throwable $e) {
                        // O '' não é inofensivo: a coluna de outra tabela some da
                        // tela sem erro, sem log e sem diferença visível de um
                        // valor realmente vazio — o sintoma clássico de
                        // "relacionamento não funciona no detalhe". Registrar é o
                        // que torna isso rastreável depois.
                        error_log('[MadForm::autoLoadDetailRows] "' . $pattern
                            . '" não resolveu no detail "' . $name . '" (model='
                            . $model . ') — célula fica VAZIA: ' . $e->getMessage());
                        $row[$field] = '';
                    }
                }
                if ($loadHook) {
                    $extra = ($loadHook)($obj, $sourceRecord);
                    if (is_array($extra)) {
                        $row = array_merge($row, $extra);
                    }
                }
                $rows[] = $row;
            }

            $normalized = FieldListColumn::normalizeRows($rows);
            $this->fields[$name] = $normalized;

            // O que esta tela está entregando ao navegador (chave => __id da
            // linha): é contra isto que o Salvar decide o que foi removido.
            $loaded = [];
            foreach ($normalized as $i => $row) {
                $key = $keys[$i] ?? null;
                if ($key !== null && $key !== '') {
                    $loaded[$key] = (string) ($row['__id'] ?? '');
                }
            }
            $this->_remember($name, $parentId, $loaded);
            if ($loaded === []) {
                $this->_rememberKeyless($name, $objects, $foreignKey);
            }
            $this->_loadedRows[$name] = ['p' => (string) $parentId, 'rows' => $read];
            unset(self::$detailLoadFailed[$name]);

            return $normalized;

        } catch (\Throwable $e) {
            // ⚠️ Este [] vazio NÃO é inofensivo: ele era o precursor de perda de
            // dados. O detail renderiza sem linhas, o usuário salva achando que
            // está tudo lá, e o reconcile do submit seguinte apagava "o que não
            // veio" — TODOS os filhos reais do registro. Model irresolúvel,
            // conexão fora do ar ou FK renomeada bastam. Devolver vazio segue
            // sendo o comportamento (lançar aqui quebraria o render inteiro do
            // form), mas silenciar era o que tornava o apagamento impossível de
            // rastrear depois.
            error_log('[MadForm::autoLoadDetailRows] falha ao carregar detail "'
                . $name . '" (model=' . $model . ', fk=' . $foreignKey
                . ', parent=' . $parentId . ') — detail renderiza VAZIO; o save '
                . 'subsequente NAO vai apagar linhas deste detail: ' . $e->getMessage());

            // Sem a lista real dos filhos, "nenhuma linha no form" é
            // indistinguível de "não consegui ler", e apagar no escuro destrói
            // dado do usuário. O que protege é o formulário NÃO guardar linha
            // nenhuma como carregada: o Salvar chega em OUTRA requisição, e só
            // o estado cifrado da tela atravessa de uma para a outra — o
            // reconcile apaga apenas o que consta lá (ver $_known).
            unset($this->_known[$name]);

            // Marca de diagnóstico (API pública, consultada pelos testes). Não
            // decide nada no Salvar: é estática do processo e, num worker de
            // longa duração, sobreviveria à requisição que falhou.
            self::$detailLoadFailed[$name] = true;

            return [];
        }
    }

    /**
     * Auto-persiste rows de field-lists e detail-forms que declaram model + foreign-key.
     * Chamado por _afterStore() após o record pai já ter ID.
     */
    private function _autoSaveDetails(object $record): void
    {
        $details = MadFormRegistry::getAutoSaveDetails();
        if (empty($details)) {
            return;
        }

        foreach ($details as $name => $meta) {
            // O token `__mad_form` diz quais detalhes gravam sozinhos — e é o
            // navegador quem o devolve. Só vale o detalhe que ESTA tela
            // desenhou, com o mesmo Model e a mesma chave estrangeira: o token
            // de outra tela gravaria linhas de outra tabela sob este registro.
            if ($this->declares()) {
                $declared = $this->_known[self::DECLARED]['d'][$name] ?? null;
                if (!is_array($declared)
                    || (string) ($declared['m'] ?? '') !== (string) ($meta['model'] ?? '')
                    || (string) ($declared['f'] ?? '') !== (string) ($meta['foreignKey'] ?? '')) {
                    $this->_refused['[' . $name . ']'] = 'o formulário recebido descreve um detalhe que esta tela não desenhou assim; as linhas não foram gravadas';
                    $this->_noteDetailNotSaved((string) $name, $record);
                    continue;
                }
            }

            // getFieldList() funciona para ambos (field-list e detail-form):
            // ambos armazenam rows em $this->fields[$name]
            $rows     = $this->getFieldList($name);
            $hook     = $this->_detailSaveHooks[$name] ?? null;
            $fileCols = MadFormRegistry::getDetailFileColumns($name);

            // As colunas de arquivo das linhas (pasta, coluna do nome, tabela
            // dos arquivos) também vêm do `__mad_form`. Com as de outra tela —
            // ou sem as desta — o arquivo ia para outra pasta ou outra tabela,
            // o nome dele para outra coluna, e o caminho que a linha traz era
            // gravado como texto. Só vale o que ESTA tela desenhou. (Detalhe sem
            // a anotação: tela aberta antes desta versão, grava como sempre.)
            $declared = $this->_known[self::DECLARED]['d'][$name] ?? null;
            $print    = MadUploadRules::detailFilesPrint($fileCols);
            if (is_array($declared['fp'] ?? null) && !isset($declared['fp'][$print]) && ($declared['fpd'] ?? null) !== $print) {
                $this->_refused['[' . $name . ']'] = 'o formulário recebido descreve as colunas de arquivo deste detalhe de um jeito que esta tela não desenhou'
                    . ' (armazenamento, pasta, coluna do nome ou tabela dos arquivos); as linhas não foram gravadas';
                $this->_noteDetailNotSaved((string) $name, $record);
                continue;
            }

            $this->_saveDetailRows($meta['model'], $meta['foreignKey'], $record, $rows, $hook, $name, $fileCols);
        }
    }

    /**
     * Details cujo carregamento FALHOU neste processo (nome => true).
     *
     * Só diagnóstico. Já foi a trava do reconcile, mas não protegia: a marca
     * nasce no render e o Salvar chega em OUTRA requisição (em que a ação roda
     * antes do render), e num worker de longa duração ela sobrevivia à
     * requisição que falhou. Quem decide o que o Salvar pode apagar é `$_known`.
     *
     * @var array<string,bool>
     */
    private static array $detailLoadFailed = [];

    /** A última carga deste detail falhou neste processo? */
    public static function detailLoadFailed(string $name): bool
    {
        return !empty(self::$detailLoadFailed[$name]);
    }

    /** Limpa o registro de falhas (usado nos testes). */
    public static function flushDetailLoadFailures(): void
    {
        self::$detailLoadFailed = [];
    }

    /**
     * Chave de linha de detail que é APRESENTAÇÃO, não coluna: o `field` de uma
     * coluna com caminho de relacionamento (`{cidade->estado->pais->nome}`). O
     * valor é resolvido no load para exibir, mas mandá-lo pro `fill()` tenta
     * gravar uma coluna inexistente — silencioso sob `$fillable`, fatal de SQL
     * num model com `$guarded = []`.
     */
    private static function isDisplayOnlyDetailKey(string $key): bool
    {
        return str_contains($key, '->') || str_contains($key, '{');
    }

    /**
     * Campo do formulário cujo nome é um caminho de RELAÇÃO do registro
     * (`divisao->subgrupo_id`): o primeiro elo é uma relação do Model, não uma
     * coluna. Coluna JSON (`config->tema`, atributo com cast) continua sendo
     * gravada pelo Eloquent como sempre.
     */
    private static function _isRelationPathField(\Illuminate\Database\Eloquent\Model $record, string $name): bool
    {
        if (!str_contains($name, '->')) {
            return false;
        }
        $first = trim(explode('->', trim($name, " \t{}"), 2)[0]);
        if ($first === '' || $record->hasCast($first) || array_key_exists($first, $record->getAttributes())) {
            return false;
        }

        return $record->isRelation($first);
    }

    // ── O que este formulário entregou ao navegador ($_known) ────────────────

    /**
     * Chaves que este formulário entregou para `$name` SOB este pai — ou null
     * quando ele não carregou nada para esse pai (leitura que falhou, tela
     * aberta sem as linhas, estado que aponta para outro registro).
     *
     * @return array<int|string,string>|null chave => __id da linha
     */
    private function _knownFor(string $name, mixed $parentId): ?array
    {
        $entry = $name !== '' ? ($this->_known[$name] ?? null) : null;
        if (!is_array($entry) || !is_array($entry['k'] ?? null)) {
            return null;
        }
        if ($parentId === null || (string) ($entry['p'] ?? '') !== (string) $parentId) {
            return null;
        }

        return $entry['k'];
    }

    /**
     * Guarda o que foi entregue (ou acabou de ser gravado) para `$name` sob
     * este pai.
     *
     * Com `$record`, o registro vale enquanto a transação em curso valer: se
     * ela for desfeita, volta ao que era. As linhas que este Salvar "apagou"
     * continuam no banco, e a tentativa seguinte precisa lembrar que o usuário
     * as removeu.
     *
     * `$pending` são as chaves que este Salvar CRIOU. Ficam marcadas (`u`) até a
     * transação mais externa confirmar: só de uma linha confirmada dá para
     * dizer, quando ela some, que alguém a removeu. A que nasceu num Salvar
     * desfeito por uma transação de fora (onde o desfazer acima não alcança)
     * nunca existiu — e é criada na tentativa seguinte, não descartada.
     *
     * `$quiet` são linhas que o próprio usuário removeu nesta tela por outro
     * componente (o anexo tirado no Upload, numa tabela que o detalhe também
     * mostra): a lista continua mandando a linha até a tela ser recarregada, e
     * ela é ignorada sem aviso — ele sabe que a removeu.
     *
     * @param array<int|string,string> $keys    chave => __id da linha
     * @param list<int|string>         $pending chaves criadas agora
     * @param list<int|string>         $quiet   chaves removidas aqui, por outro componente
     */
    private function _remember(string $name, mixed $parentId, array $keys, ?object $record = null, array $pending = [], array $quiet = []): void
    {
        if ($name === '' || $parentId === null || $parentId === '') {
            return;
        }

        $had    = array_key_exists($name, $this->_known);
        $before = $this->_known[$name] ?? null;

        $this->_known[$name] = ['p' => (string) $parentId, 'k' => $keys];
        // Colunas fora da grade (noteDetailColumns): a linha que continua na
        // tela continua com as mesmas — o navegador não as recebe de novo.
        if (is_array($before['h'] ?? null) && (string) ($before['p'] ?? '') === (string) $parentId) {
            $prints = array_intersect_key($before['h'], $keys);
            if ($prints) {
                $this->_known[$name]['h'] = $prints;
                // As colunas a que as impressões se referem vão junto.
                if (is_array($before['hc'] ?? null)) {
                    $this->_known[$name]['hc'] = $before['hc'];
                }
            }
        }
        if ($pending) {
            $this->_known[$name]['u'] = array_fill_keys($pending, 1);
        }
        if ($quiet) {
            $this->_known[$name]['g'] = array_fill_keys($quiet, 1);
        }

        $confirm = function () use ($name, $pending): void {
            foreach ($pending as $key) {
                unset($this->_known[$name]['u'][$key]);
            }
            if (isset($this->_known[$name]) && empty($this->_known[$name]['u'])) {
                unset($this->_known[$name]['u']);
            }
        };

        if ($record === null || !method_exists($record, 'getConnection')) {
            $confirm();

            return;
        }
        try {
            $connection = $record->getConnection();
            if (method_exists($connection, 'afterRollBack')) {
                $connection->afterRollBack(function () use ($name, $had, $before): void {
                    if ($had) {
                        $this->_known[$name] = $before;
                    } else {
                        unset($this->_known[$name]);
                    }
                });
            }
            // Sem transação aberta o callback roda na hora.
            $connection->afterCommit($confirm);
        } catch (\Throwable $e) {
            // Sem gerenciador de transações: o que foi gravado está gravado.
            $confirm();
        }
    }

    /**
     * Uma linha do POST que diz ser a linha `$pkVal` — e essa linha não existe
     * (mais) sob este pai. Ela já existiu e foi removida por outra tela?
     *
     *  - este formulário a entregou ou gravou (está em $known, confirmada): sim.
     *    Outra aba, ou outra pessoa, a removeu depois; recriá-la desfaria a
     *    exclusão de quem decidiu por último;
     *  - está em $known mas a transação que a criou não confirmou: não dá para
     *    dizer que existiu — é linha nova;
     *  - não está em $known e a chave é digitada na tela (não incremental e
     *    gravável): é linha nova com a chave que o usuário escolheu;
     *  - não está em $known e a chave é gerada pelo banco: se existe sob OUTRO
     *    pai, é o caso de sempre (vira linha nova daqui, nunca sequestra a
     *    alheia); se não existe em lugar nenhum — apagada ou excluída
     *    logicamente —, já foi removida.
     */
    private function _detailRowIsGone(string $cls, mixed $pkVal, ?array $known, array $unconfirmed, bool $canTypeKey): bool
    {
        if ($known !== null && array_key_exists($pkVal, $known)) {
            return !isset($unconfirmed[$pkVal]);
        }
        if ($canTypeKey) {
            return false;
        }

        return !$cls::query()->whereKey($pkVal)->exists();
    }

    /**
     * Registra linhas, anexos (nome) e marcas de um campo de seleção múltipla
     * em outra tabela (rótulo do campo => quantas) que um Salvar deixou de
     * regravar porque outra tela já os tinha removido. A resposta da ação leva
     * UM aviso com tudo (ver getPendingFlOps).
     *
     * A linha é citada como o usuário a vê: o texto dela já entre aspas
     * (`“Arruela”`, ver _goneRowLabel()) ou, na linha sem texto, a posição na
     * lista (a partir de 1).
     *
     * @param list<int|string>  $rows
     * @param list<string>      $files
     * @param array<string,int> $options
     */
    public function warnChildRowsGone(array $rows = [], array $files = [], array $options = []): void
    {
        foreach ($rows as $row) {
            $this->_goneNotice['rows'][] = is_int($row) || ctype_digit((string) $row) ? (int) $row : (string) $row;
        }
        foreach ($files as $file) {
            $this->_goneNotice['files'][] = (string) $file;
        }
        foreach ($options as $field => $count) {
            $field = (string) $field;
            $this->_goneNotice['options'][$field] = ($this->_goneNotice['options'][$field] ?? 0) + max(1, (int) $count);
        }
    }

    /**
     * Como o aviso "Itens já removidos" cita uma linha: pelo primeiro texto
     * que a tela mostrava nela, na ordem das colunas da lista, entre aspas e
     * encurtado em 60 caracteres (`“Arruela”`). A posição na lista só na
     * linha sem texto: chave, código, valor e data não dizem ao usuário qual
     * linha era.
     */
    private function _goneRowLabel(string $detailName, array $row, string $detailPk, string $fk, int $position): int|string
    {
        $declared = (array) ($this->_known[self::DECLARED]['d'][$detailName] ?? []);
        $columns  = array_map('strval', array_keys((array) ($declared['c'] ?? [])));
        $html     = (array) ($declared['z'] ?? []);

        foreach (array_unique([...$columns, ...array_map('strval', array_keys($row))]) as $column) {
            $value = $row[$column] ?? null;
            if ($column === $detailPk || $column === $fk || str_starts_with($column, '__') || !is_string($value)) {
                continue;
            }
            // Editor HTML: o texto que a célula mostra, sem as marcações.
            if (isset($html[$column])) {
                $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            $text = trim((string) preg_replace('/\s+/u', ' ', $value));
            // Duas letras, ao menos: o S/N de um switch e o código de um select não descrevem a linha.
            if (preg_match('/\p{L}.*\p{L}/su', $text) !== 1) {
                continue;
            }
            if (mb_strlen($text) > 60) {
                $text = rtrim(mb_substr($text, 0, 60)) . '…';
            }

            return '“' . $text . '”';
        }

        return $position;
    }

    /**
     * Tira da Lista de itens / Detail Form da tela as linhas que este Salvar
     * não regravou porque outra aba (ou outra pessoa) já as tinha removido
     * (op `fl_drop`, pelo `__id`). Sem isso a linha continuava na tela até o
     * F5, e cada Salvar repetia o aviso.
     *
     * @param list<string> $rowIds
     */
    private function _dropGoneRows(string $detailName, array $rowIds): void
    {
        if ($detailName === '' || $rowIds === []) {
            return;
        }
        $this->_pendingFlOps[] = ['op' => 'fl_drop', 'target' => $detailName, 'ids' => $rowIds];

        // E o formulário deixa de tê-las: o código da tela que lê a lista
        // depois do Salvar vê o mesmo que a tela.
        if (is_array($this->fields[$detailName] ?? null)) {
            $this->fields[$detailName] = array_values(array_filter(
                $this->fields[$detailName],
                static fn ($row): bool => !is_array($row) || !in_array((string) ($row['__id'] ?? ''), $rowIds, true),
            ));
        }
    }

    /** O aviso (diálogo) das linhas/anexos já removidos, ou null se não há o que avisar. */
    private function _goneNoticeOp(): ?array
    {
        $rows    = array_values(array_unique($this->_goneNotice['rows']));
        $files   = array_values(array_unique($this->_goneNotice['files']));
        $options = $this->_goneNotice['options'];
        $locked  = !empty($this->_goneNotice['locked']);
        if (!$rows && !$files && !$options && !$locked) {
            return null;
        }
        // Só posições: em ordem. Com texto, a ordem em que as linhas estavam.
        if (array_filter($rows, 'is_int') === $rows) {
            sort($rows);
        }
        // O diálogo desenha a mensagem como HTML, e o texto da linha e o nome
        // do anexo foram digitados por alguém.
        $esc   = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $rows  = array_map($esc, $rows);
        $files = array_map($esc, $files);

        $and  = ' ' . self::_text('mad.detail.and', [], 'e') . ' ';
        $list = static function (array $items) use ($and): string {
            $last = array_pop($items);

            return $items ? implode(', ', $items) . $and . $last : (string) $last;
        };

        $parts = [];
        if ($rows) {
            $parts[] = count($rows) === 1
                ? self::_text('mad.detail.gone_rows_one', ['rows' => $list($rows)], 'A linha :rows da lista já tinha sido removida em outra aba ou por outra pessoa e não foi gravada de novo.')
                : self::_text('mad.detail.gone_rows_many', ['rows' => $list($rows)], 'As linhas :rows da lista já tinham sido removidas em outra aba ou por outra pessoa e não foram gravadas de novo.');
            // O servidor não sabe se a linha foi editada nesta tela (ele guarda
            // a chave das linhas que entregou, não o conteúdo): quem editou
            // precisa saber que a edição também se perdeu.
            $parts[] = count($rows) === 1
                ? self::_text('mad.detail.gone_rows_edits_one', [], 'Se você tinha alterado essa linha nesta tela, a alteração também não foi gravada.')
                : self::_text('mad.detail.gone_rows_edits_many', [], 'Se você tinha alterado essas linhas nesta tela, as alterações também não foram gravadas.');
        }
        if ($files) {
            $parts[] = count($files) === 1
                ? self::_text('mad.detail.gone_files_one', ['files' => $list($files)], 'O anexo :files já tinha sido removido em outra aba ou por outra pessoa.')
                : self::_text('mad.detail.gone_files_many', ['files' => $list($files)], 'Os anexos :files já tinham sido removidos em outra aba ou por outra pessoa.');
        }
        foreach ($options as $field => $count) {
            $parts[] = $count === 1
                ? self::_text('mad.detail.gone_options_one', ['field' => $field], 'Em :field, uma opção que esta tela ainda mostrava marcada já tinha sido desmarcada em outra aba ou por outra pessoa e não foi marcada de novo.')
                : self::_text('mad.detail.gone_options_many', ['field' => $field, 'count' => $count], 'Em :field, :count opções que esta tela ainda mostrava marcadas já tinham sido desmarcadas em outra aba ou por outra pessoa e não foram marcadas de novo.');
        }
        // "Visível para" do Editar/Remover das linhas (fórum #526): o botão nem
        // foi desenhado para quem salvou; a mudança chegou mesmo assim.
        if ($locked) {
            $parts[] = self::_text('mad.detail.locked_rows', [], 'Alterar ou remover itens já gravados desta lista não está liberado para você: essas mudanças não foram gravadas.');
        }
        $tail   = self::_text('mad.detail.gone_tail', [], 'O restante foi salvo. Atualize a tela para ver a situação atual.');
        $reopen = self::_text('mad.detail.gone_reopen_tail', [], 'O restante foi salvo. Abra o cadastro de novo para ver a situação atual.');

        return [
            'op'      => 'alert',
            'message' => implode(' ', [...$parts, $tail]),
            // Resposta que fecha a tela (cortina, modal): ver settleNoticeTails().
            'message_closed' => implode(' ', [...$parts, $reopen]),
            'type'    => 'warning',
            'title'   => (!$rows && !$files && !$options)
                ? self::_text('mad.detail.locked_title', [], 'Alteração não liberada')
                : self::_text('mad.detail.gone_title', [], 'Itens já removidos'),
        ];
    }

    /**
     * As linhas de `$name` ficaram de fora deste Salvar (o formulário recebido
     * descreve o detalhe de outro jeito). O aviso só sai se a gravação do
     * registro CONFIRMAR: o Salvar desfeito responde com o próprio erro.
     */
    private function _noteDetailNotSaved(string $name, object $record): void
    {
        $entry = (array) ($this->_known[self::DECLARED]['d'][$name] ?? []);
        $label = is_string($entry['tl'] ?? null) ? trim($entry['tl']) : '';

        $this->_afterCommit($record, function () use ($name, $label): void {
            $this->_detailNotSaved[$name] = $label;
        });
    }

    /** O aviso (diálogo) das listas cujas linhas não foram gravadas, ou null. */
    private function _detailNotSavedNoticeOp(): ?array
    {
        $lists = $this->_detailNotSaved;
        $this->_detailNotSaved = [];
        if (!$lists) {
            return null;
        }

        $and    = ' ' . self::_text('mad.detail.and', [], 'e') . ' ';
        $labels = array_values(array_unique(array_filter($lists, static fn (string $l): bool => $l !== '')));
        // Lista sem rótulo não tem nome que a pessoa reconheça (o nome interno
        // dela não vai para a tela): o texto fala "da lista".
        if ($labels && count($labels) === count($lists)) {
            $last = array_pop($labels);
            $text = self::_text('mad.detail.not_saved_named', ['lists' => $labels ? implode(', ', $labels) . $and . $last : $last],
                'As linhas de :lists não foram gravadas: recarregue a tela e tente de novo.');
        } else {
            $text = self::_text('mad.detail.not_saved', [], 'As linhas da lista não foram gravadas: recarregue a tela e tente de novo.');
        }

        return [
            'op'      => 'alert',
            // O diálogo aceita HTML: o rótulo vem da tela e vai escapado.
            'message' => htmlspecialchars($text . ' ' . self::_text('mad.detail.not_saved_tail', [], 'O restante foi salvo.'), ENT_QUOTES, 'UTF-8'),
            'type'    => 'warning',
            'title'   => self::_text('mad.detail.not_saved_title', [], 'Linhas não gravadas'),
            // Não sai junto de uma mensagem de sucesso: ver settleNoticeTails().
            'unsaved' => true,
        ];
    }

    /** Texto do catálogo, com o texto em português de reserva quando a chave não existe. */
    /**
     * Campo de data / data e hora do formulário com uma data que não existe
     * no formato da tela (31/02/2026, 20/10/2026 24:00): o PHP a deslocaria
     * para outra data, e a conversão do getData() a deixa crua. Quem grava
     * recusa com o erro no campo.
     *
     * @throws MadValidationException
     */
    private function _rejectNonexistentDates(): void
    {
        $schema = MadFormRegistry::fromRequest();
        if (!is_array($schema) || !$schema) {
            return;
        }

        $errors = [];
        foreach ($schema as $name => $props) {
            $type = is_array($props) ? ($props['type'] ?? '') : '';
            if (($type !== 'date' && $type !== 'datetime') || !array_key_exists($name, $this->fields)) {
                continue;
            }
            $value = $this->fields[$name];
            if (!is_string($value) || !preg_match('#^\d{2}/\d{2}/\d{4}( \d{2}:\d{2}(:\d{2})?)?$#', $value = trim($value))) {
                continue;
            }
            if (self::parseDate($value) === null) {
                $errors[(string) $name] = self::_text('mad.form.date_invalid', [], 'Data inválida.');
            }
        }

        if ($errors) {
            throw new MadValidationException($errors, array_keys($errors), '', $this->_knownFieldNames($this->fields));
        }
    }

    private static function _text(string $key, array $replace, string $fallback): string
    {
        try {
            $text = mad_t($key, $replace);
        } catch (\Throwable) {
            $text = '';
        }
        if ($text !== '' && $text !== $key) {
            return $text;
        }
        foreach ($replace as $k => $v) {
            $fallback = str_replace(':' . $k, (string) $v, $fallback);
        }

        return $fallback;
    }

    /**
     * Linhas que a tela mostra SEM ter passado pelo autoLoadDetailRows():
     * carregadas pelo código da tela (`:rows`, `$form->fields[...]`,
     * `loadDetailRows()`) num detail que declara model + foreign-key. Chamado
     * pelo Blade do detail.
     *
     * Só vale no render que carregou um registro (`fill($record)`), só para
     * as linhas DESTE pai, e só acrescenta: o redesenho depois de uma ação
     * recebe as linhas que o navegador mandou, e elas não podem encolher o que
     * o servidor já entregou.
     *
     * @internal chamado pelas views do framework (field-list / detail-form)
     */
    public function noteDetailRows(string $name, string $model, string $foreignKey, array $rows): void
    {
        $this->_keylessDrawn($name, $rows);
        $source = $this->_sourceRecord;
        if (!$source || $name === '' || $foreignKey === '' || !$rows) {
            return;
        }
        if ($source instanceof \Illuminate\Database\Eloquent\Model && ($rowModel = $this->_rowModel($model)) !== null
            && ($source = $this->_rowsParent($name, $rowModel, $foreignKey)[0]) === null) {
            return;
        }
        if ($source !== $this->_sourceRecord) {
            $this->_drawing($name);
        }
        $parentPk = method_exists($source, 'getKeyName') ? $source->getKeyName() : 'id';
        $parentId = $source->$parentPk ?? null;
        if ($parentId === null || $parentId === '') {
            return;
        }

        try {
            $cls      = \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
            $detailPk = (new $cls())->getKeyName();
        } catch (\Throwable $e) {
            return;
        }

        $known   = $this->_knownFor($name, $parentId);
        $keys    = $known ?? [];
        $changed = false;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = $row[$detailPk] ?? null;
            if (!is_scalar($key) || $key === '' || array_key_exists($key, $keys)) {
                continue;
            }
            if (!array_key_exists($foreignKey, $row) || (string) $row[$foreignKey] !== (string) $parentId) {
                continue;
            }
            $keys[$key] = is_scalar($row['__id'] ?? null) ? (string) $row['__id'] : '';
            $changed    = true;
        }

        if (!$changed) {
            if ($known === null) {
                $this->_noteKeylessRows($name, $cls, $foreignKey, $parentId, $rows);
            }

            return;
        }
        if ($known !== null) {
            // Só acrescenta: as marcas do registro (`u`, `g`) ficam como estão.
            $this->_known[$name]['k'] = $keys;
        } else {
            $this->_remember($name, $parentId, $keys);
        }
    }

    /**
     * As colunas da linha que um detail NÃO mostra (nem na grade, nem no
     * editor), como estavam no banco quando a tela carregou as linhas: em
     * `$_known[$name]`, `hc` = essas colunas e `h` = por linha, a impressão
     * digital de cada uma (na ordem de `hc`).
     *
     * A linha vai inteira para o navegador e volta inteira no Salvar — com as
     * colunas que a tela não mostra no valor de quando ela abriu. Gravá-las de
     * volta desfazia o que outra tela, outra pessoa ou outro processo tivesse
     * mudado na linha nesse intervalo (a baixa do item, o custo, a situação).
     * Com a base, o Salvar grava as colunas que o detail tem e, das que ele
     * não mostra, só as que o código da tela (ou a própria tela) MUDOU — ver
     * _withoutUntouchedRowValues(). Coluna a coluna, como na lista gravada à
     * mão: com uma impressão só para a linha, mudar uma coluna fazia a linha
     * ser gravada inteira, e as outras colunas fora da grade voltavam ao valor
     * de quando a tela abriu.
     *
     * Só no render que carregou o registro (`fill($registro)`): no redesenho
     * depois de uma ação as linhas são as que o navegador mandou. A base é o
     * BANCO, não a linha entregue: o que o hook de carga ou o código da tela
     * pôs por cima de uma coluna é valor do código.
     *
     * @internal chamado pelas views do framework (field-list / detail-form),
     *           depois de registrarem as colunas do detail
     */
    public function noteDetailColumns(string $name, string $model, string $foreignKey, array $rows = []): void
    {
        $read = $this->_loadedRows[$name] ?? null;
        unset($this->_loadedRows[$name]);

        // Lista gravada à mão (a tag não diz model nem foreign-key): quem leu
        // as linhas foi o loadDetailRows() da tela, nesta requisição.
        if ($model === '' || $foreignKey === '') {
            $this->_noteHandColumns($name, $read ?? $this->_adoptHandLoad($name, $rows));

            return;
        }

        $source = $this->_sourceRecord;
        $entry  = $this->_known[$name] ?? null;
        if (!$source || $name === '' || !is_array($entry) || empty($entry['k']) || !is_array($entry['k'])) {
            return;
        }
        if ($source instanceof \Illuminate\Database\Eloquent\Model && ($rowModel = $this->_rowModel($model)) !== null
            && ($source = $this->_rowsParent($name, $rowModel, $foreignKey)[0]) === null) {
            return;
        }
        $parentId = (string) ($entry['p'] ?? '');
        if ($parentId === '' || !method_exists($source, 'getKey') || (string) $source->getKey() !== $parentId) {
            return;
        }

        $shown = MadFormRegistry::detailShownFields($name);
        if ($shown === null) {
            unset($this->_known[$name]['h'], $this->_known[$name]['hc']);

            return;
        }

        // Linhas postas no formulário pelo código da tela: lê como estão no banco.
        if ($read === null || $read['p'] !== $parentId) {
            $read = ['p' => $parentId, 'rows' => []];
            try {
                $cls = \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
                foreach ($cls::query()->where($foreignKey, '=', $source->getKey())->get() as $obj) {
                    $read['rows'][$obj->getKey()] = $obj->attributesToArray();
                }
            } catch (\Throwable $e) {
                unset($this->_known[$name]['h'], $this->_known[$name]['hc']);

                return;
            }
        }

        [$columns, $prints] = self::_columnBase(array_keys($entry['k']), (array) $read['rows'], $shown);
        if ($prints) {
            $this->_known[$name]['h']  = $prints;
            $this->_known[$name]['hc'] = $columns;
        } else {
            unset($this->_known[$name]['h'], $this->_known[$name]['hc']);
        }
    }

    /**
     * A base, coluna a coluna, das linhas `$keys` como foram lidas do banco
     * (`$rows`: chave => atributos): as colunas que a lista não mostra e, por
     * linha, a impressão digital de cada uma, na ordem das colunas.
     *
     * @param  list<int|string>                      $keys
     * @param  array<int|string,array<string,mixed>> $rows
     * @param  array<string,mixed>                   $shown colunas que a lista tem
     * @return array{0: list<string>, 1: array<int|string,string>} [colunas fora da grade, chave => impressões]
     */
    private static function _columnBase(array $keys, array $rows, array $shown): array
    {
        $columns = [];
        foreach ($keys as $key) {
            foreach (array_keys((array) ($rows[$key] ?? [])) as $column) {
                $column = (string) $column;
                if (!isset($shown[$column]) && !str_starts_with($column, '__')) {
                    $columns[$column] = true;
                }
            }
        }
        ksort($columns);
        $columns = array_map('strval', array_keys($columns));

        $prints = [];
        foreach ($keys as $key) {
            $read = $rows[$key] ?? null;
            if (!is_array($read)) {
                continue;
            }
            $print = '';
            foreach ($columns as $column) {
                $print .= array_key_exists($column, $read) ? self::_columnPrint($read[$column]) : self::NO_COLUMN_PRINT;
            }
            $prints[$key] = $print;
        }

        return [$columns, $prints];
    }

    // ── Linhas gravadas À MÃO: loadDetailRows() + saveDetailItems() ──────────
    //
    // A lista que grava sozinha (`model` + `foreign-key` na tag) tem o nome do
    // detalhe e a base das linhas no formulário. A gravada à mão não tinha:
    // o `saveDetailItems()` recebe só as linhas — inteiras, como foram para o
    // navegador — e atribuía todas as chaves, devolvendo ao banco o valor de
    // quando a tela abriu em toda coluna que a lista não mostra.
    //
    // Agora o `loadDetailRows()` entrega ao formulário o que leu (handRowsLoaded)
    // e o formulário guarda, no mesmo lugar da lista que grava sozinha
    // (`$_known[lista]`), a base das linhas: as chaves (`k`), de que Model e
    // chave estrangeira elas são (`w` — é por onde o `saveDetailItems()` acha a
    // lista sem precisar do nome) e, COLUNA A COLUNA, como estava no banco o
    // que a lista não mostra: `hc` = as colunas fora da grade, `h` = por linha,
    // a impressão digital de cada uma, na ordem de `hc`.
    //
    // Coluna a coluna, e não uma impressão só para a linha, porque quem grava
    // à mão costuma ENRIQUECER as linhas antes de salvar (põe o custo, a
    // situação). A chave que o código mudou é gravada — e só ela: com uma
    // impressão por linha, mexer numa coluna fazia a linha ser gravada inteira,
    // e as outras colunas fora da lista voltavam ao valor de quando a tela abriu.

    /** De que Model e chave estrangeira são as linhas de uma lista gravada à mão (vai em `$_known[lista]['w']`). */
    private static function _handRef(string $model, string $foreignKey): string
    {
        try {
            $resolved = \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
            if ($resolved && class_exists($resolved)) {
                $model = (new \ReflectionClass($resolved))->getName();
            }
        } catch (\Throwable $e) {
            // Model que não resolve: vale o nome como veio.
        }

        return self::_fingerprint(ltrim($model, '\\') . '|' . $foreignKey);
    }

    /**
     * O código da tela leu do banco, com `loadDetailRows()`, as linhas de uma
     * lista que ele mesmo vai gravar (`saveDetailItems()`).
     *
     * Sem o nome da lista (as linhas vão pela prop `:rows`), a carga espera a
     * lista que as desenha — ver _adoptHandLoad(). A base (chaves e impressões
     * digitais das colunas fora da grade) sai no render, quando a lista diz as
     * colunas que tem, e só vale quando as linhas chegam ao navegador — ver
     * _noteHandColumns().
     *
     * @internal chamado por MadFieldListTrait::loadDetailRows()
     *
     * @param array<int|string,string>              $ids  chave da linha => `__id` com que ela vai para o navegador
     * @param array<int|string,array<string,mixed>> $read chave da linha => atributos como estão no banco
     */
    public function handRowsLoaded(?string $name, string $model, string $foreignKey, mixed $parentId, string $keyName, array $ids, array $read): void
    {
        if ($parentId === null || $parentId === '' || $foreignKey === '') {
            return;
        }
        $load = [
            'p' => (string) $parentId, 'rows' => $read, 'hand' => true,
            'ids' => $ids, 'w' => self::_handRef($model, $foreignKey), 'pk' => $keyName,
        ];

        if ($name === null || $name === '') {
            $this->_handLoads[] = $load;
        } else {
            $this->_loadedRows[$name] = $load;
        }
    }

    /**
     * A lista `$name` (sem model na tag) está sendo desenhada com `$rows`: se
     * alguma carga do `loadDetailRows()` desta requisição ainda não tem lista e
     * estas são as linhas dela, é a carga desta lista.
     *
     * @param  list<mixed> $rows linhas que a lista desenha
     * @return array<string,mixed>|null a carga (formato de `$_loadedRows`, com `hand`)
     */
    private function _adoptHandLoad(string $name, array $rows): ?array
    {
        foreach ($this->_handLoads as $i => $load) {
            $mine = 0;
            foreach ($rows as $row) {
                $key = is_array($row) ? ($row[$load['pk']] ?? null) : null;
                if (!is_scalar($key) || $key === '') {
                    continue;   // linha nova: não diz de que carga é
                }
                if (!array_key_exists($key, $load['ids'])) {
                    continue 2; // linha de outra origem: não é esta carga
                }
                $mine++;
            }
            if ($mine === 0) {
                continue;
            }
            unset($this->_handLoads[$i]);
            $this->_handLoads = array_values($this->_handLoads);

            return $load;
        }

        return null;
    }

    /**
     * A base das linhas de uma lista gravada à mão, tirada do que o
     * `loadDetailRows()` leu nesta requisição. Fica à espera de as linhas
     * chegarem ao navegador (ver $_handBase): depois de uma ação o componente
     * é sempre redesenhado, mas a resposta costuma levar só as operações — e a
     * tela que continua mostrando as linhas de antes tem de continuar com a
     * base de antes.
     *
     * Sem carga nesta requisição não há o que anotar: a base que a tela já tem
     * fica como está.
     *
     * @param array<string,mixed>|null $load
     */
    private function _noteHandColumns(string $name, ?array $load): void
    {
        if ($name === '' || $load === null || empty($load['hand']) || empty($load['ids'])) {
            return;
        }

        // Sem as colunas da lista não há base: as linhas seguem sendo gravadas
        // inteiras (ficam só as chaves).
        $columns = [];   // colunas da linha que a lista não mostra
        $prints  = [];   // chave da linha => impressões, na ordem de $columns
        $shown   = MadFormRegistry::detailShownFields($name);
        if ($shown !== null) {
            [$columns, $prints] = self::_columnBase(array_keys($load['ids']), (array) $load['rows'], $shown);
        }

        $this->_handBase[$name] = [
            'p' => (string) $load['p'], 'k' => $load['ids'], 'h' => $prints,
            'hc' => $columns, 'w' => (string) $load['w'],
        ];
        if (isset($this->_rowsReplaced[$name])) {
            $this->_applyHandBase($name);
        }
    }

    /** As linhas da carga chegaram ao navegador: a base anotada no render passa a valer. */
    private function _applyHandBase(string $name): void
    {
        $base = $this->_handBase[$name] ?? null;
        unset($this->_handBase[$name]);
        if (!is_array($base)) {
            return;
        }

        $this->_remember($name, $base['p'], $base['k']);
        if (!isset($this->_known[$name])) {
            return;
        }
        // Carga nova: as impressões de antes eram de outra leitura do banco.
        unset($this->_known[$name]['h'], $this->_known[$name]['hc']);
        if ($base['h'] && $base['hc']) {
            $this->_known[$name]['h']  = $base['h'];
            $this->_known[$name]['hc'] = $base['hc'];
        }
        $this->_known[$name]['w'] = $base['w'];
    }

    /** Tamanho da impressão digital de UMA coluna na base das linhas gravadas à mão. */
    private const COLUMN_PRINT = 8;

    /**
     * No lugar da impressão, quando a linha não tem base para a coluna: a linha
     * lida do banco não a trouxe, ou o código da tela já mexeu nela (ver
     * _withoutUntouchedRowValues). Nunca é igual à impressão de um valor.
     */
    private const NO_COLUMN_PRINT = '--------';

    /**
     * Impressão digital do valor de UMA coluna, para dizer se o que a linha
     * traz é o que estava no banco ao carregar. Tirada do valor na forma
     * comparável (_comparable): o mesmo valor escrito de outro jeito tem a
     * mesma impressão.
     */
    private static function _columnPrint(mixed $value): string
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR;

        return substr(md5((string) json_encode(self::_comparable($value), $flags)), 0, self::COLUMN_PRINT);
    }

    /**
     * `$value` numa forma em que o MESMO valor é sempre igual, venha do banco
     * (`attributesToArray()`), do navegador (JSON) ou do código da tela:
     *
     *  - vazio e nulo são a mesma coisa (o Salvar grava `''` como NULL);
     *  - número é número: 10, 10.0 e '10'; 1.5 e '1.50'. Só o número escrito
     *    do jeito comum — '007' e '1e3' são texto (um código, não um valor);
     *  - verdadeiro/falso são 1/0;
     *  - data: com 'T' ou espaço, com ou sem segundos e fração zerada, e a data
     *    sozinha é a meia-noite dela ('2026-10-08' = '2026-10-08 00:00:00').
     *    Com fuso ('Z', '-03:00') é outro valor que o sem fuso;
     *  - o resto é comparado como texto, exato (espaço e maiúscula contam).
     *
     * Na dúvida, diferente: a coluna tida por mudada é gravada com o que o
     * código passou — o contrário faria o valor que ele atribuiu se perder.
     */
    private static function _comparable(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            $value = $value->format('Y-m-d H:i:s');
        } elseif (is_object($value)) {
            $value = method_exists($value, '__toString')
                ? (string) $value
                : json_decode((string) json_encode($value), true);
        }

        if (is_array($value)) {
            return array_map([self::class, '_comparable'], $value);
        }
        if ($value === null || $value === '') {
            return null;
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_float($value)) {
            if (is_nan($value) || is_infinite($value)) {
                return (string) $value;
            }
            $value = sprintf('%.10F', $value);
        }
        $text = (string) $value;

        // Número escrito do jeito comum: sem zero à esquerda, sem expoente.
        if (preg_match('/^(-?)(0|[1-9]\d*)(?:\.(\d+))?$/', $text, $m)) {
            $fraction = rtrim($m[3] ?? '', '0');
            $number   = $m[2] . ($fraction !== '' ? '.' . $fraction : '');

            return ($m[1] === '-' && $number !== '0' ? '-' : '') . $number;
        }

        // Data, com ou sem hora.
        if (preg_match('/^(\d{4}-\d{2}-\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2})(?:\.(\d+))?)?)?(Z|[+-]\d{2}:?\d{2})?$/i', $text, $m)) {
            $fraction = rtrim($m[5] ?? '', '0');

            return $m[1] . ' ' . (($m[2] ?? '') !== '' ? $m[2] : '00') . ':' . (($m[3] ?? '') !== '' ? $m[3] : '00')
                . ':' . (($m[4] ?? '') !== '' ? $m[4] : '00')
                . ($fraction !== '' ? '.' . $fraction : '')
                . strtoupper(str_replace(':', '', $m[6] ?? ''));
        }

        return $text;
    }

    /**
     * O que o `saveDetailItems()` atribui a uma linha que JÁ existe e tem base:
     * as colunas que a lista tem e, das que ela não mostra, só as que o código
     * MUDOU — a chave cujo valor na linha é outro que não o que estava no banco
     * ao carregar (ver _comparable) e a chave que a linha carregada nem tinha.
     * A coluna fora da lista que a linha traz igual à base não é atribuída: o
     * que está no banco agora pode ser de outra pessoa. É a mesma régua do
     * `$each`, que atribui só o que quer.
     *
     * Sem `$name`, a lista é a que o `loadDetailRows()` carregou com este
     * Model e esta chave estrangeira, sob este pai, e que entregou a linha.
     * Linha sem base (carregada de outro jeito, montada inteira pelo código,
     * tela aberta antes desta versão): `$assign` volta inteiro, como sempre foi.
     *
     * @internal chamado por MadFieldListTrait::saveDetailItems()
     *
     * @param  array<string,mixed> $assign colunas a atribuir (a linha como o código a passou, sem a chave e sem `__*`)
     * @return array<string,mixed>
     */
    public function handRowAssign(string $model, string $foreignKey, mixed $parentId, object $instance, array $assign, ?string $name = null): array
    {
        $key = self::_existingKey($instance);
        if ($key === null) {
            return $assign;
        }

        if ($name === null || $name === '') {
            $ref  = self::_handRef($model, $foreignKey);
            $name = null;
            foreach ($this->_known as $candidate => $entry) {
                if (is_array($entry) && ($entry['w'] ?? null) === $ref
                    && (string) ($entry['p'] ?? '') === (string) $parentId
                    && is_array($entry['k'] ?? null) && array_key_exists($key, $entry['k'])) {
                    $name = (string) $candidate;
                    break;
                }
            }
            if ($name === null) {
                return $assign;
            }
        }

        $base    = $this->_knownFor($name, $parentId) !== null ? ($this->_known[$name]['h'][$key] ?? null) : null;
        $columns = $this->_known[$name]['hc'] ?? null;
        if (!is_string($base) || !is_array($columns) || strlen($base) !== count($columns) * self::COLUMN_PRINT) {
            return $assign;
        }

        // As colunas da lista como a tela as registrou (as mesmas com que a
        // base foi tirada no render); sem o token, o que a tela declarou no estado.
        MadFormRegistry::fromRequest();
        $shown = MadFormRegistry::detailShownFields($name);
        if ($shown === null && is_array($this->_known[self::DECLARED]['d'][$name]['c'] ?? null)) {
            $shown = array_fill_keys(array_map('strval', array_keys($this->_known[self::DECLARED]['d'][$name]['c'])), true);
        }
        if ($shown === null) {
            return $assign;
        }

        $at = array_flip(array_map('strval', $columns));
        foreach ($assign as $column => $value) {
            $column = (string) $column;
            // Coluna da lista: sempre. Coluna que a base não tinha: o código a pôs.
            if (isset($shown[$column]) || !isset($at[$column])) {
                continue;
            }
            if (substr($base, $at[$column] * self::COLUMN_PRINT, self::COLUMN_PRINT) === self::_columnPrint($value)) {
                unset($assign[$column]);
            }
        }

        return $assign;
    }

    /**
     * Impressão digital — UMA para a linha — das colunas que o detail NÃO
     * mostra: `$columns` (os atributos do Model da linha) menos `$shown`. É a
     * base que a versão anterior gravava no estado; só serve à tela que foi
     * aberta com ela (ver _withoutUntouchedRowValues).
     *
     * Os valores passam pelo navegador antes de voltar: vazio e nulo são a
     * mesma coisa (o Salvar já grava `''` como NULL). 10.0 volta como 10, e
     * a impressão digital (JSON) já não distingue os dois.
     *
     * @param array<string,mixed> $row
     * @param array<string,true>  $shown
     * @param list<int|string>    $columns
     */
    private static function _rowFingerprint(array $row, array $shown, array $columns): string
    {
        $plain = static function (mixed $value) use (&$plain): mixed {
            if (is_array($value)) {
                return array_map($plain, $value);
            }
            return $value === '' ? null : $value;
        };

        $rest = [];
        foreach ($columns as $column) {
            $column = (string) $column;
            if (isset($shown[$column]) || str_starts_with($column, '__')) {
                continue;
            }
            $rest[$column] = array_key_exists($column, $row) ? ['v' => $plain($row[$column])] : [];
        }
        ksort($rest);

        return self::_fingerprint($rest);
    }

    /**
     * Tira de `$assign` (o que vai ser atribuído a uma linha que JÁ existe) as
     * colunas que o detail não mostra e que voltaram do navegador iguais ao
     * que estava no banco ao carregar: ninguém mexeu nelas nesta tela, e o que
     * está no banco agora pode ser de outra pessoa.
     *
     * A decisão é COLUNA A COLUNA (a mesma régua da lista gravada à mão —
     * handRowAssign):
     *
     *  - coluna que o detail tem: sempre atribuída;
     *  - coluna fora da grade com o valor da base: fica como está no banco;
     *  - coluna fora da grade com OUTRO valor: o código da tela mexeu nela
     *    (`setRows()`, o gancho de carga, o `df_add` de um before-add). É
     *    atribuída — e passa a ser do código até a tela ser recarregada: volta
     *    a ser gravada a cada Salvar, mesmo que o código a devolva ao valor de
     *    quando a tela abriu;
     *  - chave que a linha carregada nem tinha (coluna que o Model esconde em
     *    `$hidden`): foi o código que a pôs, e é atribuída quando é coluna da
     *    tabela. O que o código acrescenta só para exibir, ou uma relação que
     *    veio junto, não é.
     *
     * Antes a base era uma impressão só para a linha: bastava o código mudar
     * UMA coluna fora da grade para a linha ser gravada inteira, e as outras
     * colunas que a grade não mostra voltavam ao valor de quando a tela abriu.
     *
     * Sem base para a linha (linha nova, linhas injetadas por op, tela aberta
     * antes de o formulário anotar as linhas): a linha é gravada inteira, como
     * sempre. Com a base da versão anterior (uma impressão por linha, sem as
     * colunas em `hc`) vale a regra dela até a tela ser recarregada: qualquer
     * coluna fora da grade diferente grava a linha inteira.
     *
     * @param  array<string,mixed> $row    linha como veio do navegador
     * @param  array<string,mixed> $assign colunas a atribuir
     * @return array<string,mixed>
     */
    private function _withoutUntouchedRowValues(string $detailName, mixed $parentId, object $instance, array $row, array $assign): array
    {
        $key = self::_existingKey($instance);
        if ($key === null || $this->_knownFor($detailName, $parentId) === null) {
            return $assign;
        }
        $print = $this->_known[$detailName]['h'][$key] ?? null;
        $shown = is_string($print) ? MadFormRegistry::detailShownFields($detailName) : null;
        if ($shown === null) {
            return $assign;
        }

        $columns = $this->_known[$detailName]['hc'] ?? null;
        if (!is_array($columns)) {
            // Base da versão anterior: uma impressão para a linha inteira.
            if (self::_rowFingerprint($row, $shown, array_keys($instance->attributesToArray())) !== $print) {
                unset($this->_known[$detailName]['h'][$key]);

                return $assign;
            }

            return array_intersect_key($assign, $shown);
        }
        if (strlen($print) !== count($columns) * self::COLUMN_PRINT) {
            return $assign;   // base que não é destas colunas: sem base
        }

        $at = array_flip(array_map('strval', $columns));
        foreach ($assign as $column => $value) {
            $column = (string) $column;
            if (isset($shown[$column])) {
                continue;
            }
            if (!isset($at[$column])) {
                if (!$this->_isRowStorable($instance, $column)) {
                    unset($assign[$column]);
                }
                continue;
            }
            $offset = $at[$column] * self::COLUMN_PRINT;
            if (substr($print, $offset, self::COLUMN_PRINT) === self::_columnPrint($value)) {
                unset($assign[$column]);
                continue;
            }
            // O código mexeu: daqui em diante a coluna é dele.
            $print = substr_replace($print, self::NO_COLUMN_PRINT, $offset, self::COLUMN_PRINT);
        }
        $this->_known[$detailName]['h'][$key] = $print;

        return $assign;
    }

    /**
     * Uma chave que a linha carregada do banco não tinha tem para onde ir no
     * Model da linha? — é coluna da tabela dele (a que o Model esconde em
     * `$hidden`, por exemplo) ou ele a trata num mutator. Sem conseguir ler as
     * colunas da tabela, vale o de sempre: quem decide é o `fill()` do Model.
     */
    private function _isRowStorable(object $instance, string $column): bool
    {
        if (!$instance instanceof \Illuminate\Database\Eloquent\Model) {
            return true;
        }
        $columns = $this->_tableColumns($instance);
        if ($columns === null || isset($columns[strtolower($column)])) {
            return true;
        }

        try {
            return $instance->hasSetMutator($column) || $instance->hasAttributeSetMutator($column);
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * Chave da linha de `$name` que este formulário gravou e que a tela ainda
     * mostra SEM a chave — a linha nova, identificada pelo `__id` (a tela não é
     * redesenhada depois do Salvar, e o navegador não fica sabendo a chave que
     * o banco deu). Null quando o formulário não conhece a linha.
     *
     * É por ela que a célula Arquivos de uma linha nova, numa tela redesenhada
     * inteira, lê os arquivos que acabaram de ser gravados: sem a chave ela
     * abria vazia, e o Salvar seguinte apagava os arquivos como removidos.
     *
     * @internal chamado pela view do framework (field-list)
     */
    public function knownRowKey(string $name, string $rowId): int|string|null
    {
        $keys = $rowId !== '' ? ($this->_known[$name]['k'] ?? null) : null;
        if (!is_array($keys)) {
            return null;
        }
        $key = array_search($rowId, $keys, true);

        return $key === false ? null : $key;
    }

    /**
     * Os anexos que o campo mostra: caminho => nome exibido, quando ele não é
     * o do arquivo (`name-column`) — o aviso de anexo já removido cita esse
     * nome, e a linha que o guardava já não existe quando o aviso sai. O nome
     * igual ao do arquivo não ocupa o estado ('').
     *
     * @param list<string>          $paths
     * @param array<string, string> $labels
     * @return array<string, string>
     */
    private static function _uploadKeys(array $paths, array $labels): array
    {
        $keys = [];
        foreach ($paths as $path) {
            $path = (string) $path;
            if ($path === '' || !mb_check_encoding($path, 'UTF-8')) {
                continue;   // fora de UTF-8 não cabe no estado da tela
            }
            $label       = is_scalar($labels[$path] ?? null) ? trim((string) $labels[$path]) : '';
            $keys[$path] = ($label !== '' && $label !== self::_storedFileLabel($path)) ? mb_substr($label, 0, 120) : '';
        }

        return $keys;
    }

    /**
     * O registro (pai) para o qual este formulário entregou `$name` ao
     * navegador — ou null quando não entregou nada (cadastro novo ainda não
     * salvo, leitura que falhou ao abrir).
     *
     * @internal chamado pela view do framework (multi-file-field)
     */
    public function knownParent(string $name): ?string
    {
        $entry = $this->_known[$name] ?? null;
        if (!is_array($entry) || !is_array($entry['k'] ?? null) || (string) ($entry['p'] ?? '') === '') {
            return null;
        }

        return (string) $entry['p'];
    }

    /**
     * Arquivos que um Upload Múltiplo está desenhando — `$paths` null quando a
     * leitura falhou (o campo sai vazio).
     *
     * Passa a valer quando o HTML for entregue (renderDelivered): na resposta
     * parcial o render é descartado e o campo continua mostrando o que
     * mostrava.
     *
     * @internal chamado pela view do framework (multi-file-field)
     *
     * @param list<string>|null     $paths
     * @param array<string, string> $labels caminho => nome que o campo exibe
     */
    public function noteUploadFiles(string $name, mixed $parentId, ?array $paths, array $labels = []): void
    {
        if ($name === '' || $parentId === null || $parentId === '') {
            return;
        }

        $this->_rendering[$name] = ['p' => (string) $parentId, 'k' => self::_uploadKeys($paths ?? [], $labels)];
    }

    // ── O que o render desenhou × o que chegou ao navegador ──────────────────

    /**
     * O HTML do render que acabou de rodar VAI para o navegador (abertura da
     * tela, redesenho completo, tela embutida): o que os campos desenharam
     * passa a ser o que este formulário entregou.
     *
     * Existe porque nem todo render chega ao navegador: depois de uma ação o
     * componente é sempre renderizado, mas a resposta costuma levar só as
     * operações (toast, valores) e o HTML é descartado. Um campo que relê o
     * banco a cada render não pode trocar a base do Salvar pelo que está no
     * banco AGORA se a tela continua mostrando o que mostrava: o Salvar
     * apagaria a ligação (ou o arquivo) que outra pessoa incluiu nesse meio
     * tempo e esta tela nunca exibiu.
     *
     * @internal chamado por MadComponent::_wrapRenderedHtml()
     */
    public function renderDelivered(): void
    {
        $this->_beforeDraw = $this->_uploadsNoted = [];

        // As opções que os campos de seleção múltipla ofereceram neste render.
        foreach ($this->_renderingOffered as $name => $entry) {
            $this->_openDeclared();
            $this->_known[self::DECLARED]['q'][(string) $name] = $entry;
        }
        $this->_renderingOffered = [];

        // Leitura do pivô que o campo não chegou a conferir contra as opções
        // (view que só chama loadPivotSelected): vale o que foi lido.
        foreach ($this->_pivotRead as $name => $read) {
            if (!isset($this->_rendering[$name])) {
                $this->_rendering[$name] = ['p' => $read['p'], 'k' => array_fill_keys($read['links'] ?? [], '')];
            }
        }
        $this->_pivotRead = [];

        // As linhas que este render desenhou chegam ao navegador: é contra elas
        // que o formulário confere o que volta nas colunas fora da grade.
        foreach ($this->_renderingRows as $name => $prints) {
            if (!isset($this->_known[self::DECLARED]['d'][$name])) {
                continue;
            }
            if ($prints) {
                $this->_known[self::DECLARED]['d'][$name]['s'] = $prints;
            } else {
                unset($this->_known[self::DECLARED]['d'][$name]['s']);
            }
        }
        $this->_renderingRows = [];

        // Os caminhos de arquivo dessas linhas: o que o navegador pode devolver
        // nas colunas de arquivo (fw#533).
        foreach ($this->_renderingFileCells as $name => $prints) {
            $this->_setDeliveredCellPaths((string) $name, $prints);
        }
        $this->_renderingFileCells = [];

        // A forma das colunas de arquivo de cada detalhe que este render entrega.
        foreach ($this->_renderingDetailFiles as $name => $print) {
            if (isset($this->_known[self::DECLARED]['d'][$name])) {
                $this->_known[self::DECLARED]['d'][$name]['fpd'] = $print;
            }
        }
        $this->_renderingDetailFiles = [];

        // Listas gravadas à mão: a base do que o loadDetailRows() leu.
        foreach (array_keys($this->_handBase) as $name) {
            $this->_applyHandBase((string) $name);
        }

        $this->_attachButtonsRedrawn();
        $this->_uploadListsDelivered();

        foreach (array_keys($this->_rendering) as $name) {
            $this->_deliverRendered((string) $name);
        }
        $this->_rendering = [];

        foreach (preg_filter('/^' . self::BARE_ROWS . '/', '', array_keys($this->_known)) as $field) {
            $this->_checklistsDrawn += isset($this->_rowsDelivered[$field]) ? [] : [$field => ['items' => [], 'key' => '']]; // fora deste render: sai
        }
        foreach ($this->_checklistsDrawn as $field => $drawn) {
            $this->_noteBareRows((string) $field, $drawn['items'], $drawn['key'], null, $this->_action !== null && isset($this->_choiceSetNow[$field]));
        }
    }

    /** O que este render desenhou para `$name` vira o que o formulário entregou. */
    private function _deliverRendered(string $name): void
    {
        $entry = $this->_rendering[$name] ?? null;
        unset($this->_rendering[$name]);
        if ($entry === null) {
            return;
        }
        if (!empty($entry['add']) && $this->_knownFor($name, $entry['p']) !== null) {
            // Só acrescenta: as marcas do registro (`u`) ficam como estão.
            $this->_known[$name]['k'] = $this->_known[$name]['k'] + $entry['k'];
        } else {
            $attached = $this->_knownFor($name, $entry['p']) !== null ? ($this->_known[$name]['a'] ?? []) : [];
            $untold   = $this->_knownFor($name, $entry['p']) !== null ? ($this->_known[$name]['w'] ?? []) : [];
            $this->_remember($name, $entry['p'], $entry['k']);
            if ($untold && isset($this->_known[$name])) {
                $this->_known[$name]['w'] = $untold;   // a célula recriada reencontra o arquivo novo e o manda de novo
            }
            if ($attached && isset($this->_known[$name])) {
                $this->_known[$name]['a'] = $attached;   // o arquivo pode ainda estar no botão
            }
            if (array_key_exists('v', $entry) && isset($this->_known[$name])) {
                $this->_known[$name]['v'] = (string) $entry['v'];
            }
        }
    }

    // ── Campos gravados na própria coluna: o que o campo entregou ────────────

    /**
     * O render em curso desenha este campo com o que veio do REGISTRO — e não
     * com o que o navegador acabou de mandar de volta, nem com o que o
     * formulário já guardava de uma tela que continua aberta?
     *
     * Estes campos (seleção por vírgula, Upload por vírgula, arquivo único) se
     * desenham a partir do valor que o formulário guarda. Num redesenho depois
     * de uma ação esse valor é o que o navegador mandou (com as marcas que o
     * usuário fez e ainda não salvou) ou o de quando a tela abriu: tomá-lo por
     * "o que a tela entregou" faria o Salvar ignorar o que o usuário desmarcou
     * e recusar, como "desmarcado por outra pessoa", o que ele marcou.
     */
    private function _rendersFromRecord(string $name, mixed $parentId): bool
    {
        if ($this->_sourceRecord !== null) {
            return true;    // fill($record) neste request: o valor é o do banco
        }
        if ($this->_knownFor($name, $parentId) !== null) {
            return false;   // a tela já tem base: o redesenho não a troca
        }
        $posted = $_POST['mad_model'] ?? null;

        return !(is_array($posted) && array_key_exists($name, $posted));
    }

    /**
     * O que um campo de seleção múltipla gravado na PRÓPRIA coluna (por
     * vírgula) desenhou marcado: os itens da coluna que estão entre as opções.
     * É a base do Salvar — o item da coluna que a lista não mostra (opção
     * inativa, lista filtrada, opção que não carregou) não está aqui, não volta
     * no POST, e ninguém o desmarcou.
     *
     * Passa a valer quando o HTML for entregue (renderDelivered).
     *
     * @internal chamado por MadRenderContext::selectionRendered()
     *
     * @param list<int|string> $shown
     */
    public function selectionShown(string $name, mixed $parentId, array $shown): void
    {
        if ($name === '') {
            return;
        }
        if ($parentId === null || $parentId === '') {
            $parentId = $this->knownParent($name);
        }
        if ($parentId === null || !$this->_rendersFromRecord($name, $parentId)) {
            return;
        }

        $this->_rendering[$name] = [
            'p' => (string) $parentId,
            'k' => array_fill_keys(self::selectionKeys($shown), ''),
        ];
    }

    /**
     * Os arquivos que um Upload Múltiplo gravado na PRÓPRIA coluna (por
     * vírgula) está mostrando. O Salvar só tira da coluna (e do disco) o
     * arquivo que consta aqui e que o usuário removeu do campo.
     *
     * Passa a valer quando o HTML for entregue (renderDelivered).
     *
     * @internal chamado pela view do framework (multi-file-field)
     *
     * @param list<string> $paths
     */
    public function columnFilesShown(string $name, mixed $parentId, array $paths): void
    {
        if ($name === '') {
            return;
        }
        if ($parentId === null || $parentId === '') {
            $parentId = $this->knownParent($name);
        }
        if ($parentId === null || !$this->_rendersFromRecord($name, $parentId)) {
            return;
        }

        $this->noteUploadFiles($name, $parentId, $paths);
    }

    /**
     * O arquivo que um campo de arquivo ÚNICO gravado no disco está mostrando
     * (`$path` vazio = nenhum). O Salvar só remove o arquivo que a tela
     * mostrou, e não regrava na coluna o caminho de quando a tela abriu.
     *
     * Passa a valer quando o HTML for entregue (renderDelivered).
     *
     * @internal chamado por MadRenderContext::fileRendered()
     */
    public function fileShown(string $name, mixed $parentId, string $path): void
    {
        if ($name === '') {
            return;
        }
        if ($parentId === null || $parentId === '') {
            $parentId = $this->knownParent($name);
        }
        if ($parentId === null || !$this->_rendersFromRecord($name, $parentId)) {
            return;
        }

        $this->_rendering[$name] = [
            'p' => (string) $parentId,
            'k' => $path !== '' ? [$path => ''] : [],
            'v' => $path,
        ];
    }

    // ── Seleção múltipla em outra tabela (pivô): o que o campo entregou ──────

    /**
     * Um campo de seleção múltipla em mode=table leu do banco as ligações do
     * registro aberto — ou tentou: `$links` null é a leitura que falhou (o
     * campo abre sem marca nenhuma).
     *
     * Só anota a leitura deste render; quem decide o que foi entregue é o
     * pivotShown() (o que o campo de fato desenhou marcado) e o
     * renderDelivered() (se o HTML chegou ao navegador).
     *
     * @internal chamado por MadRenderContext::loadPivotSelected()
     *
     * @param list<int|string>|null $links
     */
    public function pivotLoaded(string $name, mixed $parentId, ?array $links): void
    {
        if ($name === '' || $parentId === null || $parentId === '') {
            return;
        }

        $this->_pivotRead[$name] = [
            'p'     => (string) $parentId,
            'links' => $links === null ? null : self::selectionKeys($links),
        ];
    }

    /**
     * O que o campo de seleção múltipla em mode=table DESENHOU marcado
     * (`$shown`). A base do Salvar é isso, não tudo o que está na tabela de
     * ligação: a ligação com um item que a fonte das opções não trouxe (fonte
     * filtrada, opções que não carregaram, item que quem está logado não
     * enxerga) não aparece na tela, não volta no POST — e ninguém a desmarcou.
     *
     * Nada muda aqui: o que este render desenhou só passa a valer quando o
     * HTML for entregue (renderDelivered).
     *
     * Seleção lida do banco NESTE render → o que foi desenhado vira a base.
     * Leitura que falhou → base VAZIA: "nada marcado" no Salvar seguinte não
     * desmarca ninguém.
     *
     * Seleção que NÃO veio do banco neste render (o código da tela a entregou,
     * ou é a que o navegador mandou na ação) → a base só CRESCE, e só com as
     * marcas que existem como ligação (`$readLinks`): a marca que o usuário
     * acabou de fazer ainda não é ligação de ninguém, e a lista que o
     * navegador manda não pode encolher o que o servidor entregou.
     *
     * @internal chamado por MadRenderContext::pivotRendered()
     *
     * @param list<int|string>               $shown
     * @param callable(): list<int|string>   $readLinks lê as ligações do banco (pode lançar)
     */
    public function pivotShown(string $name, mixed $parentId, array $shown, callable $readLinks): void
    {
        if ($name === '' || $parentId === null || $parentId === '') {
            return;
        }
        $shown = self::selectionKeys($shown);
        $read  = $this->_pivotRead[$name] ?? null;
        unset($this->_pivotRead[$name]);

        if ($read !== null && $read['p'] === (string) $parentId) {
            $this->_rendering[$name] = [
                'p' => (string) $parentId,
                'k' => array_fill_keys(array_values(array_intersect($read['links'] ?? [], $shown)), ''),
            ];

            return;
        }

        $known = $this->_knownFor($name, $parentId);
        $ask   = array_values(array_filter(
            $shown,
            static fn (string $id): bool => $known === null || !array_key_exists($id, $known)
        ));
        if (!$ask) {
            return;
        }

        try {
            $links = self::selectionKeys($readLinks());
        } catch (\Throwable $e) {
            return;   // sem conseguir conferir, nada entra na base
        }
        $add = array_fill_keys(array_values(array_intersect($ask, $links)), '');
        if ($add) {
            $this->_rendering[$name] = ['p' => (string) $parentId, 'k' => $add, 'add' => true];
        }
    }

    // ── Coluna Arquivos da Lista de itens: o que cada célula entregou ────────

    /** Nome, em `$_known`, da célula Arquivos de UMA linha da lista (o "pai" é a linha). */
    private static function _cellKnownName(string $detail, string $field, mixed $itemId): string
    {
        return $detail . '::' . $field . '::' . (string) $itemId;
    }

    /**
     * Arquivos que a célula Arquivos (`type="files"`) de uma linha da Lista de
     * itens está desenhando: as linhas da tabela neta lidas para ela — ou
     * `$keys` null quando a leitura falhou (a célula abre sem arquivos). O
     * Salvar só apaga o arquivo que a célula entregou e que o usuário tirou.
     * Vale também para a célula `type="multifile"` (os caminhos gravados na
     * própria linha — ver _rowMultiFiles).
     *
     * Passa a valer quando o HTML for entregue (renderDelivered). Leitura que
     * falhou → base VAZIA: o Salvar não apaga nenhum arquivo da linha.
     *
     * @internal chamado pela view do framework (field-list)
     *
     * @param list<string>|null $keys chave de cada arquivo (caminho no disco, "id:<n>" no banco)
     */
    public function noteCellFiles(string $detail, string $field, mixed $itemId, ?array $keys): void
    {
        if ($detail === '' || $field === '' || $itemId === null || $itemId === '') {
            return;
        }

        $shown = [];
        foreach ($keys ?? [] as $key) {
            $key = (string) $key;
            if ($key !== '' && mb_check_encoding($key, 'UTF-8')) {   // fora de UTF-8 não cabe no estado da tela
                $shown[$key] = '';
            }
        }
        $this->_rendering[self::_cellKnownName($detail, $field, $itemId)] = ['p' => (string) $itemId, 'k' => $shown];
    }

    /** Chave do registro de linhas criadas/apagadas neste Salvar (ver $_rowsTouched). */
    private static function _rowsTouchedKey(string $class, string $fk, mixed $parentId): string
    {
        return ltrim($class, '\\') . '|' . $fk . '|' . (string) $parentId;
    }

    /** Anota uma linha filha que outro componente deste formulário criou ('created') ou apagou ('gone'). */
    private function _rowTouched(string $what, object $child, string $fk, mixed $parentId): void
    {
        $key = method_exists($child, 'getKey') ? $child->getKey() : null;
        if ($key === null || $key === '') {
            return;
        }
        $this->_rowsTouched[self::_rowsTouchedKey(get_class($child), $fk, $parentId)][$what][(string) $key] = true;
    }

    /**
     * Grava as linhas de um detail (Lista de itens / Detail Form) e remove as
     * que o usuário tirou.
     *
     * Cada linha é decidida por ELA MESMA, não pela primeira do POST:
     *   - traz a chave de uma linha deste pai → atualiza essa linha;
     *   - não traz chave, mas é uma linha que este formulário já gravou (mesmo
     *     `__id`: a tela não é redesenhada depois de um Salvar) → atualiza a
     *     mesma linha, em vez de criar outra e apagar a anterior;
     *   - o resto → linha nova.
     *
     * E só é APAGADA a linha que este formulário entregou ao navegador
     * (`$_known`) e que não voltou. Antes era "tudo o que não veio": bastava a
     * primeira linha não ter chave (linha nova no topo) para todas as linhas
     * do pai serem apagadas e recriadas com outra chave, e bastava a lista não
     * ter carregado para o Salvar apagar o que o usuário nem viu.
     *
     * Antes de qualquer escrita, a chave para outro cadastro que uma linha vai
     * GRAVAR passa pelas regras de referência do Model dela — ver
     * _guardRowReferences(). Uma linha recusada recusa o Salvar inteiro.
     *
     * @throws ReferenceViolation linha com a chave de um cadastro que quem salva não enxerga
     *
     * @param string        $model  Classe do model Eloquent do filho
     * @param string        $fk     Coluna FK no model filho
     * @param object        $mestre Record pai (já com ID)
     * @param array         $rows   Rows do formulário
     * @param callable|null $hook   fn($detalhe, $mestre, $formRow): void
     */
    private function _saveDetailRows(
        string      $model,
        string      $fk,
        object      $mestre,
        array       $rows,
        ?callable   $hook = null,
        string      $detailName = '',
        array       $fileColumns = []
    ): void {
        $pk       = $mestre->getKeyName();
        $parentId = $mestre->$pk;

        // Listas de itens da LINHA (fw#251): saem da linha antes de qualquer
        // conta — não são coluna dela — e são gravadas depois da linha.
        $nestedMeta = $detailName !== '' ? (array) ($this->_known[self::DECLARED]['d'][$detailName]['n'] ?? []) : [];
        $nestedRows = [];   // __id da linha => nome da lista => itens
        if ($nestedMeta) {
            foreach ($rows as $i => $row) {
                foreach ($nestedMeta as $nestedName => $_) {
                    if (!is_array($row) || !array_key_exists($nestedName, $row)) {
                        continue;
                    }
                    if (is_array($row[$nestedName]) && is_scalar($row['__id'] ?? null) && (string) $row['__id'] !== '') {
                        $nestedRows[(string) $row['__id']][$nestedName] = $row[$nestedName];
                    }
                    unset($rows[$i][$nestedName]);
                }
            }
        }

        // Filtra rows completamente vazias
        $rows = array_values(array_filter($rows, static function (array $row): bool {
            foreach ($row as $k => $v) {
                if (str_starts_with($k, '__')) continue;
                if (self::isDisplayOnlyDetailKey($k)) continue;
                if (trim((string)($v ?? '')) !== '') return true;
            }
            return false;
        }));

        // Classe e chave do model FILHO — nem toda tabela de detalhe se chama
        // `id`. Com a chave errada nenhuma linha era reconhecida e toda linha
        // filha era destruida e recriada a cada gravacao (PK nova, e qualquer
        // coluna fora da field-list perdida).
        $cls        = $model;
        $detailPk   = 'id';
        $hasKey     = true;
        $canTypeKey = false;   // a chave é digitada na tela (não incremental e gravável)?
        try {
            $__cls = \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
            if ($__cls && class_exists($__cls)) {
                $__probe  = new $__cls();
                // Nome REAL da classe: `model="OsAnexo"` chega aqui como alias
                // do autoloader, e o que outro componente anotou em
                // $_rowsTouched está pelo get_class() da linha.
                $cls      = get_class($__probe);
                $detailPk = $__probe->getKeyName();
                $hasKey   = $this->_detailHasKeyColumn($__probe);
                $canTypeKey = !$__probe->getIncrementing() && $__probe->isFillable((string) $detailPk);
            }
        } catch (\Throwable $e) {}

        // O que este formulário entregou para este detail SOB este pai (null =
        // não carregou) e, pelo `__id`, as linhas que ele mesmo já gravou.
        $known   = $this->_knownFor($detailName, $parentId);
        $touched = $this->_rowsTouched[self::_rowsTouchedKey($cls, $fk, $parentId)] ?? [];
        // "Visível para" do Editar/Remover das linhas (fórum #526), decidido
        // para quem salva: linha já gravada não muda nem sai.
        $locks   = $detailName !== '' ? $this->detailRowLocks($detailName) : ['edit' => false, 'remove' => false];

        // Tabela filha SEM coluna de chave (tabela legada importada): as linhas
        // não têm identidade — não há o que atualizar. A sincronização é trocar
        // as linhas que esta tela mostrou ou gravou pelas que vieram, e só elas
        // (ver MadFormKeylessRows).
        if (!$hasKey) {
            // Sem chave não dá para separar a linha nova da que já estava:
            // gravar seria trocar todas. Com o Editar ou o Remover travado e o
            // pai já com linhas, o conjunto fica como está.
            // Idem com coluna "Visível para" negada (fórum #545): trocar as linhas
            // perderia o valor que quem salva não recebeu.
            $hidden = $detailName !== '' && $this->deniedDetailKeys($detailName) !== [];
            if (($locks['edit'] || $locks['remove'] || $hidden) && $cls::query()->where($fk, '=', $parentId)->exists()) {
                if (count($rows) !== $cls::query()->where($fk, '=', $parentId)->count()) {
                    $this->noteLockedDetailRows($detailName, ($locks['edit'] || $hidden) ? ['*'] : [], ($locks['edit'] || $hidden) ? [] : ['*']);
                }

                return;
            }
            $shown = $this->_known[$detailName]['r'] ?? null;
            $rows  = $this->_withoutStoredByCode($detailName, $cls, $fk, $parentId, $rows, $shown ?? []);
            $lines = [];
            foreach ($rows as $position => $row) {
                // Sem a coluna, não há número gerado para o banco devolver.
                $lines[] = [$row, (new $cls())->setIncrementing(false), $position + 1];
            }
            $values = $this->_guardRowReferences($cls, $fk, $parentId, $lines, $detailName, $fileColumns);

            $insert = function () use ($lines, $values, $fk, $parentId, $hook, $mestre, $detailName, $fileColumns): void {
                foreach ($lines as $i => [$row, $instance, $at]) {
                    try {
                        $this->_persistDetailInstance($instance, $fk, $parentId, $row, $hook, $mestre, $detailName, $fileColumns, $values[$i] ?? null);
                    } catch (\Illuminate\Database\QueryException|\Mad\Database\ReferenceScopeViolation $e) {
                        throw self::rowDbRefusal($e, $this->rowLabels($detailName), $detailName, $at) ?? $e;
                    }
                }
            };
            try {
                $this->_replaceKeylessRows($detailName, $cls, $fk, $parentId, $shown,
                    $known !== null && empty($touched['created']), $mestre, $insert);
            } catch (KeylessRowsUnclear) {
                $this->_noteDetailNotSaved($detailName, $mestre);
            }

            return;
        }

        $byRowId = [];
        foreach ($known ?? [] as $knownKey => $knownRowId) {
            if ($knownRowId !== '') {
                $byRowId[$knownRowId] = $knownKey;
            }
        }

        $unconfirmed = $known !== null ? (array) ($this->_known[$detailName]['u'] ?? []) : [];
        $quiet       = $known !== null ? (array) ($this->_known[$detailName]['g'] ?? []) : [];

        // ── 1) Quem é cada linha do POST ────────────────────────────────────
        $plan    = [];   // [linha, __id, instância existente | null, posição na lista]
        $frozen  = [];   // [linha, __id, instância] — já gravadas, com o Editar travado (fórum #526)
        $kept    = [];   // chaves das linhas deste pai que voltaram no POST
        $stale   = [];   // chave => __id das linhas que outra tela já removeu
        $staleAt = [];   // como o aviso cita essas linhas (_goneRowLabel)
        $silent  = [];   // chave => __id das que o usuário removeu aqui, pelo Upload

        foreach ($rows as $position => $row) {
            $rowId = is_scalar($row['__id'] ?? null) ? (string) $row['__id'] : '';
            // Sem (int): PK de texto ('ABC-1') viraria 0 e o whereKey erraria.
            $pkVal = (is_scalar($row[$detailPk] ?? null) && !empty($row[$detailPk])) ? $row[$detailPk] : null;
            if ($pkVal === null && $rowId !== '' && isset($byRowId[$rowId])) {
                $pkVal = $byRowId[$rowId];
            }

            // Linha que o Upload Múltiplo desta tela (mesma tabela) acabou de
            // apagar porque o usuário removeu o anexo: não é para voltar — e ele
            // não precisa de aviso, foi ele quem removeu.
            if ($pkVal !== null && isset($touched['gone'][(string) $pkVal])) {
                $silent[$pkVal] = $rowId;
                continue;
            }

            // Eloquent: carregar por pk p/ que save() faça UPDATE (setar id num
            // model novo causaria INSERT). ESCOPADO ao pai (fk): sem isso um
            // cliente podia passar o id de uma linha de OUTRO pai/tenant e
            // re-parenteá-la (IDOR de linha). Fora do escopo do pai → trata como
            // nova (INSERT), nunca sequestra a linha alheia.
            $instance = $pkVal !== null
                ? $cls::query()->where($fk, '=', $parentId)->whereKey($pkVal)->first()
                : null;
            if ($instance) {
                $kept[$instance->getKey()] = true;
            } elseif ($pkVal !== null && isset($quiet[$pkVal])) {
                // Removida num Salvar anterior desta mesma tela (pelo Upload); a
                // lista, que não foi recarregada, continua mandando a linha.
                $silent[$pkVal] = $rowId;
                continue;
            } elseif ($pkVal !== null && $this->_detailRowIsGone($cls, $pkVal, $known, $unconfirmed, $canTypeKey)) {
                // A tela (desatualizada) ainda mostra uma linha que outra aba, ou
                // outra pessoa, já removeu. NÃO volta: nem como estava, nem com
                // o que foi editado aqui — quem removeu por último decidiu. O
                // resto do Salvar segue, e o usuário é avisado.
                $stale[$pkVal] = $rowId;
                $staleAt[]     = $this->_goneRowLabel($detailName, $row, (string) $detailPk, $fk, $position + 1);
                continue;
            }
            // Editar travado: a linha que já existe fica como está no banco —
            // nem colunas, nem arquivos, nem a lista de itens dela.
            if ($instance && $locks['edit']) {
                $frozen[] = [$row, $rowId, $instance];
                continue;
            }
            $plan[] = [$row, $rowId, $instance, $position + 1];
        }
        if ($staleAt) {
            $this->warnChildRowsGone($staleAt);
            $this->_dropGoneRows($detailName, array_values(array_filter($stale, static fn ($id): bool => $id !== '')));
        }

        // ── 1b) As chaves para outro cadastro que as linhas vão gravar ──────
        // Antes de apagar ou gravar o que for: a linha recusada não pode
        // deixar as outras gravadas pela metade.
        $lines = [];
        foreach ($plan as [$row, , $instance, $at]) {
            $lines[] = [$row, $instance ?? new $cls(), $at];
        }
        $values = $this->_guardRowReferences($cls, $fk, $parentId, $lines, $detailName, $fileColumns);

        // ── 2) O que apagar ─────────────────────────────────────────────────
        if ($known !== null) {
            // A linha que a tela mostrou e o usuário removeu. Linha que nunca
            // passou por esta tela (outra pessoa incluiu depois, outro
            // componente criou neste mesmo Salvar) não está em $known.
            $remove = array_diff(array_keys($known), array_keys($kept), array_keys($stale), array_keys($silent));
        } elseif ($kept !== []) {
            // Sem registro do que a tela mostrou (linhas injetadas por op,
            // tela aberta antes desta versão), mas o POST trouxe linhas que SÃO
            // deste pai: o navegador tinha a lista, e o que falta nela foi
            // removido. Menos o que nasceu neste Salvar por outro componente.
            $remove = array_diff(
                $cls::query()->where($fk, '=', $parentId)->pluck($detailPk)->all(),
                array_keys($kept),
                array_keys($touched['created'] ?? [])
            );
        } else {
            // A tela não carregou as linhas deste pai e o POST não prova que
            // as tinha: gravar o que veio é seguro, apagar o resto não.
            $remove = [];
        }

        // Remover travado: a linha que não voltou continua no banco — e na
        // lembrança da tela, que segue sem mandá-la.
        $removedLocked = [];
        $keepKnown     = [];
        if ($locks['remove'] && $remove) {
            foreach ($remove as $key) {
                $removedLocked[] = $key;
                $keepKnown[$key] = (string) ($known[$key] ?? '');
            }
            $remove = [];
        }

        if ($nestedMeta && $remove) {
            $this->_deleteNestedOf($nestedMeta, $detailName, array_values($remove));
        }

        // Antes de gravar: a linha que entra pode ocupar o lugar da que sai num
        // índice único (trocar o produto de uma linha, gerar as parcelas de novo).
        $this->_deleteDetailRows($cls, $fk, $parentId, $detailPk, array_values($remove), $fileColumns);

        // ── 3) Grava: atualiza as que já existem, insere as novas ───────────
        $saved   = [];   // chave => __id
        $pending = [];   // chaves criadas agora (ou ainda não confirmadas)
        foreach ($plan as $i => [$row, $rowId, $instance, $at]) {
            $isNew      = $instance === null;
            $instance ??= new $cls();
            try {
                $this->_persistDetailInstance($instance, $fk, $parentId, $row, $hook, $mestre, $detailName, $fileColumns, $values[$i] ?? null);
            } catch (\Illuminate\Database\QueryException|\Mad\Database\ReferenceScopeViolation $e) {
                throw self::rowDbRefusal($e, $this->rowLabels($detailName), $detailName, $at) ?? $e;
            }

            $key = method_exists($instance, 'getKey') ? $instance->getKey() : null;
            if ($key !== null && $key !== '') {
                $saved[$key] = $rowId;
                if ($isNew || isset($unconfirmed[$key])) {
                    $pending[] = $key;
                }
            }
            if ($nestedMeta && isset($nestedRows[$rowId])) {
                $this->_saveNestedLists($nestedMeta, $nestedRows[$rowId], $detailName, $instance);
            }
        }

        // As linhas travadas continuam da tela; a que chegou alterada vai para o aviso.
        $editedLocked = [];
        foreach ($frozen as [$row, $rowId, $instance]) {
            $key = $instance->getKey();
            $saved[$key] = $rowId;
            if ($this->_lockedRowChanged($instance, $parentId, $row, $detailName, $fileColumns, $fk)) {
                $editedLocked[] = $key;
            }
        }
        $this->noteLockedDetailRows($detailName, $editedLocked, $removedLocked);

        // A partir daqui a tela "tem" as linhas que gravou — e continua lembrando
        // das que outra tela removeu: enquanto não for recarregada, ela vai
        // mandá-las de novo a cada Salvar.
        $this->_remember($detailName, $parentId, $saved + $keepKnown + $stale + $silent, $mestre, $pending, array_keys($silent));
    }

    /**
     * A linha já gravada `$instance` chegou do navegador diferente do banco?
     * (fórum #526: só decide o aviso — com o Editar travado ela não é gravada
     * de qualquer jeito.) Compara pelo próprio Model, depois dos casts: o que
     * a linha atribuiria, num clone, e se algum arquivo novo veio para ela.
     */
    private function _lockedRowChanged(object $instance, mixed $parentId, array $row, string $detailName, array $fileColumns, string $fk): bool
    {
        $rowId = (string) ($row['__id'] ?? '');
        foreach ($fileColumns as $field => $_) {
            if ($this->_madFlFilesFor($detailName, $rowId, (string) $field)) {
                return true;
            }
        }
        if (!$instance instanceof \Illuminate\Database\Eloquent\Model) {
            return false;
        }
        try {
            $probe  = clone $instance;
            $values = $this->_detailRowValues($probe, $parentId, $row, $detailName, $fileColumns);
            $this->_saveSchema ??= MadFormRegistry::fromRequest();
            $probe->fill($this->_numericEmptyNotNull($probe, $values, $this->_saveSchema));

            return array_diff_key($probe->getDirty(), [$fk => true]) !== [];
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * A tabela do model filho tem a coluna da chave? O `getKeyName()` responde
     * 'id' mesmo quando a tabela não tem chave nenhuma (tabela legada). Sem
     * conseguir consultar o schema, vale o caso comum: tem.
     */
    private function _detailHasKeyColumn(object $probe): bool
    {
        $keyName = (string) ($probe->getKeyName() ?? '');
        if ($keyName === '') {
            return false;
        }

        $cacheKey = get_class($probe) . '|' . $keyName;
        if (!array_key_exists($cacheKey, $this->_detailKeyColumnCache)) {
            try {
                $this->_detailKeyColumnCache[$cacheKey] = \Illuminate\Support\Facades\Schema::connection($probe->getConnectionName())
                    ->hasColumn($probe->getTable(), $keyName);
            } catch (\Throwable $e) {
                $this->_detailKeyColumnCache[$cacheKey] = true;
            }
        }

        return $this->_detailKeyColumnCache[$cacheKey];
    }

    /**
     * Exclui a linha de um detalhe (ou de uma Lista de itens da linha) e, se
     * ela saiu DE FATO do banco, os arquivos dela (fórum #274, decisão do dono:
     * "só quando de fato excluir do banco de dados"). O arquivo e a pasta dele
     * (#269) saem quando a transação confirmar — se ela for desfeita, a linha
     * volta com o arquivo.
     *
     * Ficam com o arquivo: a linha cujo Model recusa a exclusão (`deleting`
     * devolve false), a exclusão lógica (HasMadSoftDeletes com a coluna,
     * SoftDeletes do Laravel: a linha continua no banco, marcada) e o caminho
     * que outra linha da mesma tabela ainda usa ({@see _discardFile()}). Arquivo
     * no banco (BLOB) não tem o que apagar no disco.
     *
     * @param array<string, mixed> $fileColumns coluna => meta do arquivo (`kind`/`storage`/`multi`) ou 'f'|'m'
     */
    private function _deleteRowWithFiles(object $row, array $fileColumns): void
    {
        $this->_noteDiskColumns($row, $fileColumns, true);
        $paths = $this->_rowFilePaths($row, $fileColumns);
        $grand = $row instanceof \Illuminate\Database\Eloquent\Model ? $this->_grandchildFiles($row, $fileColumns) : [];

        if ($row->delete() === false) {
            return;
        }
        if (($paths === [] && $grand === []) || !$row instanceof \Illuminate\Database\Eloquent\Model) {
            return;
        }
        // Exclusão lógica: a linha continua no banco (com ou sem escopo).
        if ($row->newQueryWithoutScopes()->whereKey($row->getKey())->toBase()->useWritePdo()->exists()) {
            return;
        }
        foreach ($paths as [$column, $path]) {
            $this->_discardFile($path, $row, $column);
        }
        // Anexos da tabela neta (coluna Arquivos): só os que o banco levou junto
        // (`on delete cascade`). O anexo que continua no banco fica com o arquivo.
        foreach ($grand as [$child, $column, $path]) {
            if (!$child->newQueryWithoutScopes()->whereKey($child->getKey())->toBase()->useWritePdo()->exists()) {
                $this->_discardFile($path, $child, $column);
            }
        }
    }

    /**
     * Os anexos da linha na tabela neta (coluna Arquivos, `kind=grandchild`),
     * no disco: [registro do anexo, coluna do caminho, caminho].
     *
     * @param  array<string, mixed> $fileColumns
     * @return list<array{0:\Illuminate\Database\Eloquent\Model,1:string,2:string}>
     */
    private function _grandchildFiles(\Illuminate\Database\Eloquent\Model $row, array $fileColumns): array
    {
        $out = [];
        foreach ($fileColumns as $meta) {
            if (!is_array($meta) || ($meta['kind'] ?? '') !== 'grandchild' || (($meta['storage'] ?? 'disk') === 'db')) {
                continue;
            }
            $model  = (string) ($meta['model'] ?? '');
            $fk     = (string) ($meta['foreignKey'] ?? '');
            $column = (string) ($meta['pathColumn'] ?? '');
            if ($model === '' || $fk === '' || $column === '' || $row->getKey() === null) {
                continue;
            }
            try {
                $cls = \Mad\Form\ModelOptionsLoader::resolveModelClass($model);
                foreach ($cls::query()->where($fk, '=', $row->getKey())->get() as $child) {
                    foreach (self::_cellPaths($child->$column ?? null) as $path) {
                        if (!str_starts_with($path, 'data:')) {
                            $out[] = [$child, $column, $path];
                        }
                    }
                }
            } catch (\Throwable) {
                continue;   // tabela neta que não abre: o anexo fica como estava
            }
        }

        return $out;
    }

    /**
     * Os caminhos de arquivo gravados na linha, pelas colunas de arquivo do
     * detalhe: arquivo único, vários (lista por vírgula) e `multifile`. Fora:
     * arquivo no banco (BLOB), a tabela neta e o `data:` gravado na coluna.
     *
     * @param  array<string, mixed>        $fileColumns
     * @return list<array{0:string,1:string}> [coluna, caminho]
     */
    private function _rowFilePaths(object $row, array $fileColumns): array
    {
        $out = [];
        foreach ($fileColumns as $column => $meta) {
            if (is_array($meta) && ((($meta['kind'] ?? '') === 'grandchild') || (($meta['storage'] ?? 'disk') === 'db'))) {
                continue;
            }
            foreach (self::_cellPaths($row->$column ?? null) as $path) {
                if (!str_starts_with($path, 'data:')) {
                    $out[] = [(string) $column, $path];
                }
            }
        }

        return $out;
    }

    /**
     * Apaga linhas filhas deste pai, uma a uma, pelo Model: é o `delete()` da
     * instância que conhece a exclusão lógica da tabela (HasMadSoftDeletes /
     * SoftDeletes) e dispara `deleting`/`deleted` — auditoria e observers. O
     * `delete()` na consulta apagava a linha de vez, sem evento nenhum.
     *
     * A linha cujo Model recusa a exclusão (`deleting` devolve false) fica.
     *
     * @param list<int|string> $keys
     */
    private function _deleteDetailRows(string $cls, string $fk, mixed $parentId, string $detailPk, array $keys, array $fileColumns = []): void
    {
        if (!$keys) {
            return;
        }

        // Chave de texto que parece número ('7') volta do estado como inteiro
        // (chave de array do PHP); num banco que não converte sozinho, comparar
        // a coluna de texto com um inteiro é erro de SQL.
        if ((new $cls())->getKeyType() === 'string') {
            $keys = array_map('strval', $keys);
        }

        foreach (array_chunk($keys, 200) as $chunk) {
            $orphans = $cls::query()->where($fk, '=', $parentId)->whereIn($detailPk, $chunk)->get();
            foreach ($orphans as $orphan) {
                $this->_deleteRowWithFiles($orphan, $fileColumns);
            }
        }
    }

    /**
     * O que uma linha do navegador atribui à instância dela: os escalares da
     * linha, menos o que não é coluna (metadado `__*`, coluna de exibição com
     * caminho de relacionamento, coluna de arquivo) e menos a chave VAZIA — a
     * linha nova não tem chave, e a reconhecida pelo `__id` já foi carregada
     * com a dela; num model sem `$fillable` restrito, o NULL iria para o INSERT
     * (o Postgres recusa) ou para o UPDATE da chave.
     *
     * Na linha que já existe, as colunas que o detail não mostra e em que
     * ninguém mexeu não são regravadas. E a chave gerada pelo banco, as
     * colunas de controle e a empresa nunca vêm da linha do navegador.
     *
     * @param  array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function _detailRowValues(object $instance, mixed $parentId, array $row, string $detailName, array $fileColumns): array
    {
        $keyName = $instance instanceof \Illuminate\Database\Eloquent\Model ? $instance->getKeyName() : null;

        $assign = [];
        foreach ($row as $k => $v) {
            if (str_starts_with($k, '__')) continue;
            if (self::isDisplayOnlyDetailKey($k)) continue;  // chain `{a->b->c}`: não é coluna
            if (isset($fileColumns[$k])) continue;   // coluna de arquivo: tratada à parte
            if ($k === $keyName && ($v === '' || $v === null)) continue;
            $assign[$k] = ($v === '') ? null : $v;
        }
        if (!$instance instanceof \Illuminate\Database\Eloquent\Model) {
            return $assign;
        }

        return $this->_withoutScreenGuarded(
            $instance,
            $this->_withoutUntouchedRowValues($detailName, $parentId, $instance, $row, $assign),
            $detailName !== '' ? $detailName : '-',
        );
    }

    /**
     * As chaves para outro cadastro que as linhas de um detail vão GRAVAR
     * passam pelas regras de referência (`exists`) do Model da linha — as que
     * a plataforma gera quando a coluna aponta para um cadastro da unidade ou
     * para um usuário. O campo de tabela da linha só lista o que quem salva
     * enxerga; sem isto a requisição alterada gravava o número que quisesse (o
     * cliente de outra unidade), porque só o formulário principal chamava
     * `rules()`.
     *
     * Só o que MUDA na linha é conferido: a chave que ela já tem gravada volta
     * igual no Salvar de quem não mexeu nela, mesmo apontando para um cadastro
     * que essa pessoa não enxerga (o administrador definiu alguém de outra
     * unidade). E só o que vem do navegador: o que o gancho de gravação atribui
     * depois é valor do código.
     *
     * Todas as linhas são conferidas ANTES de qualquer escrita, e uma recusada
     * recusa o Salvar. Model sem regra de referência: nada é calculado aqui
     * (devolve vazio, e cada linha segue como sempre).
     *
     * @param  list<array{0: array<string,mixed>, 1: object, 2: int}> $lines [linha, instância (a que existe ou uma nova), posição na lista]
     * @return list<array<string,mixed>> o que cada linha atribui, na ordem de `$lines` (vazio = não foi preciso calcular)
     *
     * @throws ReferenceViolation
     */
    private function _guardRowReferences(string $cls, string $fk, mixed $parentId, array $lines, string $detailName, array $fileColumns): array
    {
        // Antes de qualquer escrita, como as chaves: data e hora que não existem.
        $this->_guardRowDates($detailName, $lines);
        $this->guardRowTimes($detailName, $lines);

        $guarded = $lines !== [] ? ReferenceGuard::columns($cls) : [];
        $editor  = $lines !== [] ? $this->_rowEditorGuards($detailName) : [];
        if ($guarded === [] && $editor === []) {
            return [];
        }

        $values = [];
        $check  = [];
        foreach ($lines as $i => [$row, $instance, $position]) {
            $values[$i] = $this->_detailRowValues($instance, $parentId, $row, $detailName, $fileColumns);
            $check[]    = [$position, $instance, $values[$i]];
        }

        $errors = $guarded !== [] ? self::rowReferenceErrors($cls, $guarded, $fk, $check, $this->rowLabels($detailName), $detailName, true) : [];
        if ($errors) {
            throw new ReferenceViolation($errors);
        }
        if ($editor !== []) {
            $this->_guardRowEditorFields($detailName, $editor, $check);
        }

        return $values;
    }

    /**
     * O que o editor de `$detailName` desenhou e o Salvar confere na coluna da
     * linha: `q` (seleção múltipla: campo => fonte das opções) e `i` (Imagem
     * sem `storage`: campo => limites). Vazio = nada a conferir.
     *
     * @return array{q?: array<string, array<string,mixed>>, i?: array<string, array<string,mixed>>}
     */
    private function _rowEditorGuards(string $detailName): array
    {
        if ($detailName === '' || !$this->declares()) {
            return [];
        }
        $entry = (array) ($this->_known[self::DECLARED]['d'][$detailName] ?? []);

        return array_filter([
            'q' => is_array($entry['q'] ?? null) ? $entry['q'] : [],
            'i' => is_array($entry['i'] ?? null) ? $entry['i'] : [],
        ]);
    }

    /**
     * As conferências que o formulário principal faz na seleção múltipla por
     * vírgula (#197: a marca NOVA tem de estar na fonte das opções) e na
     * Imagem sem `storage` (#192: Tamanho máximo e Tipos aceitos), aplicadas
     * ao que cada linha do editor de um Detail Form vai GRAVAR.
     *
     * Pela anotação do estado cifrado da tela (`@fields.d[detalhe]`), nunca
     * pelo formulário `__mad_form` que o navegador devolve. O que a linha já
     * tem gravado não é conferido de novo: a marca de um item que quem salva
     * não enxerga, a imagem de antes do limite. Uma linha recusada recusa o
     * Salvar inteiro, com a lista, a linha e o motivo.
     *
     * @param array{q?: array<string, array<string,mixed>>, i?: array<string, array<string,mixed>>} $editor
     * @param list<array{0: int, 1: object, 2: array<string,mixed>}>                               $lines [posição, instância (a que existe ou uma nova), o que a linha atribui]
     *
     * @throws ReferenceViolation
     */
    private function _guardRowEditorFields(string $detailName, array $editor, array $lines): void
    {
        $labels = null;
        $errors = [];
        foreach ($lines as [$position, $instance, $values]) {
            $model = $instance instanceof \Illuminate\Database\Eloquent\Model ? $instance : null;
            $stored = static fn (string $column) => ($model !== null && $model->exists) ? $model->getRawOriginal($column) : null;

            foreach ((array) ($editor['q'] ?? []) as $column => $source) {
                $column = (string) $column;
                $value  = $values[$column] ?? null;
                if (!is_array($source) || !array_key_exists($column, $values) || is_array($value)
                    || ($model !== null && !$model->isFillable($column))) {
                    continue;
                }
                // O que entra: as marcas do valor menos as que a coluna já tem
                // (por vírgula, de antes, ou com o separador do campo).
                $separator = is_string($source['s'] ?? null) && $source['s'] !== '' ? $source['s'] : ',';
                $raw       = $stored($column);
                $current   = self::selectionKeys($raw);
                if ($separator !== ',') {
                    $current = array_merge($current, self::selectionKeys($raw, $separator));
                }
                $entering = array_values(array_diff(self::selectionKeys($value, $separator), $current));
                if ($entering !== [] && self::_outsideOptions($source, $entering) !== []) {
                    $errors[$detailName . '.' . $position . '.' . $column] = $this->_rowEditorMessage(
                        $labels, $detailName, $position,
                        self::_text('mad.form.selection_invalid', [], 'Um dos itens marcados não pode ser gravado: ele não está na sua lista ou não existe mais.'),
                    );
                    ReferenceGuard::logRefused(sprintf('uma marca do campo "%s" da linha %d da lista "%s"', $column, $position, $detailName));
                }
            }

            foreach ((array) ($editor['i'] ?? []) as $column => $limits) {
                $column = (string) $column;
                $value  = $values[$column] ?? null;
                if (!is_array($limits) || !is_string($value) || $value === ''
                    || ($model !== null && !$model->isFillable($column))) {
                    continue;
                }
                // A imagem que a linha JÁ tem volta inteira em todo Salvar.
                $raw = $stored($column);
                if (is_string($raw) && $raw === $value) {
                    continue;
                }
                $problem = MadUploadRules::inlineImageProblem($value, $limits);
                if ($problem !== null) {
                    $errors[$detailName . '.' . $position . '.' . $column] = $this->_rowEditorMessage($labels, $detailName, $position, $problem);
                }
            }
        }

        if ($errors) {
            throw new ReferenceViolation($errors);
        }
    }

    /**
     * Recusa do banco ao gravar UMA linha de lista (obrigatório sem valor,
     * texto grande demais, formato, valor repetido) dita como recusa da linha:
     * "Na lista Tamanhos, linha 2: O campo Tamanho é obrigatório.", com o
     * rótulo da COLUNA da lista. Sem isto a exceção subia ao `onSave` e o
     * aviso usava os rótulos do formulário: a coluna `nome` da lista virava
     * "O campo Nome da categoria é obrigatório." (fw#306). `null` = recusa
     * que não é de um campo: quem chama relança a original.
     *
     * @internal usado também por MadFieldListTrait::saveDetailItems()
     *
     * @param array{list?: string, columns?: array<string,string>} $labels rótulos da lista (rowLabels)
     */
    public static function rowDbRefusal(\Throwable $e, array $labels, string $name, int $position): ?ReferenceViolation
    {
        // Chave da linha para um cadastro que quem salva não enxerga
        // (ScopedReferences): a mesma frase, com o rótulo da coluna da lista.
        if ($e instanceof \Mad\Database\ReferenceScopeViolation) {
            $column  = trim((string) ($labels['columns'][$e->column] ?? ''));
            $message = \Mad\Database\ReferenceScopeViolation::text($column !== '' ? $column : $e->label);
            $list    = (string) ($labels['list'] ?? '');
            ReferenceGuard::logRefused(sprintf('a coluna "%s" da linha %d da lista "%s"', $e->column, $position, $list !== '' ? $list : $name));

            return new ReferenceViolation([$name . '.' . $position . '.' . $e->column => $list !== ''
                ? self::_text('mad.form.row_invalid', ['list' => $list, 'row' => $position, 'message' => $message], 'Na lista :list, linha :row: :message')
                : self::_text('mad.form.row_invalid_unnamed', ['row' => $position, 'message' => $message], 'Linha :row: :message')]);
        }

        $found = \Mad\Ui\MadDbErrorMessage::classify($e);
        $kinds = [
            \Mad\Ui\MadDbErrorMessage::REQUIRED, \Mad\Ui\MadDbErrorMessage::TOO_LONG,
            \Mad\Ui\MadDbErrorMessage::INVALID, \Mad\Ui\MadDbErrorMessage::UNIQUE,
        ];
        if ($found === null || !in_array($found['kind'], $kinds, true)) {
            return null;
        }
        $message = \Mad\Ui\MadDbErrorMessage::for($e, (array) ($labels['columns'] ?? []));
        if ($message === null) {
            return null;
        }

        $list = (string) ($labels['list'] ?? '');
        $text = $list !== ''
            ? self::_text('mad.form.row_invalid', ['list' => $list, 'row' => $position, 'message' => $message], 'Na lista :list, linha :row: :message')
            : self::_text('mad.form.row_invalid_unnamed', ['row' => $position, 'message' => $message], 'Linha :row: :message');

        return new ReferenceViolation([$name . '.' . $position . '.' . (string) ($found['columns'][0] ?? 'row') => $text]);
    }

    /**
     * Data / data e hora do editor de um Detail Form com uma data que não existe
     * (31/02/2026, 20/10/2026 24:00) — fórum #334. A conversão das linhas
     * (MadFormRegistry::transformRowsWith) a deixa no formato da tela, e o banco
     * recusaria com "Um dos valores informados não está no formato esperado".
     * Aqui ela é apontada na lista, na linha e no campo, como no formulário
     * principal (_rejectNonexistentDates). Uma linha recusada recusa o Salvar.
     *
     * @param list<array{0: array<string,mixed>, 1: object, 2: int}> $lines [linha, instância, posição]
     *
     * @throws ReferenceViolation
     */
    private function _guardRowDates(string $detailName, array $lines): void
    {
        $columns = MadFormRegistry::detailDateColumns($detailName);
        if ($columns === [] || $lines === []) {
            return;
        }

        $labels = null;
        $errors = [];
        foreach ($lines as [$row, , $position]) {
            foreach ($columns as $column => $type) {
                $value = is_array($row) ? ($row[$column] ?? null) : null;
                if (!is_string($value) || !preg_match('#^\d{2}/\d{2}/\d{4}( \d{2}:\d{2}(:\d{2})?)?$#', $value = trim($value))) {
                    continue;
                }
                if (self::parseDate($value) === null) {
                    $labels ??= $this->rowLabels($detailName);
                    $label   = trim((string) ($labels['columns'][$column] ?? '')) ?: $column;
                    $errors[$detailName . '.' . $position . '.' . $column] = $this->_rowEditorMessage(
                        $labels, $detailName, (int) $position,
                        $label . ': ' . self::_text('mad.form.date_invalid', [], 'Data inválida.'),
                    );
                }
            }
        }

        if ($errors) {
            throw new ReferenceViolation($errors);
        }
    }

    /**
     * Coluna Hora de um Field List (fórum #500) com uma hora que não existe
     * (25:00, 08:75) ou que não é hora: o seletor do navegador não deixa
     * digitar, mas o envio pode chegar alterado, e o banco recusaria (ou
     * gravaria outra coisa). Aqui ela é apontada na lista, na linha e na
     * coluna, antes de qualquer escrita. Uma linha recusada recusa o Salvar.
     *
     * @internal usado também por MadFieldListTrait::saveDetailItems()
     *
     * @param list<array{0: array<string,mixed>, 1: mixed, 2: int}> $lines [linha, instância, posição a partir de 1]
     *
     * @throws ReferenceViolation
     */
    public function guardRowTimes(string $detailName, array $lines): void
    {
        $columns = MadFormRegistry::rowTimeColumns($detailName);
        if ($columns === [] || $lines === []) {
            return;
        }

        $labels = null;
        $errors = [];
        foreach ($lines as [$row, , $position]) {
            foreach ($columns as $column) {
                $value = is_array($row) ? ($row[$column] ?? null) : null;
                if ($value === null || (is_string($value) && trim($value) === '')) {
                    continue;
                }
                if (is_string($value) && MadFormRegistry::normalizeTime($value) !== null) {
                    continue;
                }
                $labels ??= $this->rowLabels($detailName);
                $label   = trim((string) ($labels['columns'][$column] ?? '')) ?: $column;
                $errors[$detailName . '.' . $position . '.' . $column] = $this->_rowEditorMessage(
                    $labels, $detailName, (int) $position,
                    $label . ': ' . self::_text('mad.form.time_invalid', [], 'Hora inválida.'),
                );
            }
        }

        if ($errors) {
            throw new ReferenceViolation($errors);
        }
    }

    /** "Na lista Itens, linha 2: <motivo>" (rótulos lidos uma vez só). */
    private function _rowEditorMessage(?array &$labels, string $detailName, int $position, string $message): string
    {
        $labels ??= $this->rowLabels($detailName);

        return $labels['list'] !== ''
            ? self::_text('mad.form.row_invalid', ['list' => $labels['list'], 'row' => $position, 'message' => $message], 'Na lista :list, linha :row: :message')
            : self::_text('mad.form.row_invalid_unnamed', ['row' => $position, 'message' => $message], 'Linha :row: :message');
    }

    /**
     * Confere, linha a linha, as chaves para outro cadastro que cada linha vai
     * gravar (ver _guardRowReferences) e devolve os erros prontos para o
     * usuário: a lista, a linha e a mensagem da regra.
     *
     * @internal usado também por MadFieldListTrait::saveDetailItems()
     *
     * @param  array<string,string>                                        $guarded colunas com regra de referência (ReferenceGuard::columns)
     * @param  list<array{0: int, 1: ?object, 2: array<string,mixed>}>     $lines   [posição na lista, instância da linha (a que existe ou uma nova) | null, o que a linha atribui]
     * @param  array{list: string, columns: array<string,string>}          $labels  rótulos da tela (rowLabels)
     * @param  bool                                                        $viaFill a linha é atribuída pelo `fill()` do Model (a coluna fora do `$fillable` não é gravada)
     * @return array<string,string> `lista.linha.coluna` => mensagem
     */
    public static function rowReferenceErrors(string $cls, array $guarded, string $fk, array $lines, array $labels, string $name = '', bool $viaFill = false): array
    {
        $errors = [];
        foreach ($lines as [$position, $instance, $values]) {
            $model   = $instance instanceof \Illuminate\Database\Eloquent\Model ? $instance : null;
            $changed = [];
            foreach ($values as $column => $value) {
                $column = (string) $column;
                // A chave estrangeira do pai é posta pelo Salvar, não pela linha.
                if (!isset($guarded[$column]) || $column === $fk
                    || ($viaFill && $model !== null && !$model->isFillable($column))
                    || ($model !== null && self::_sameReference($model, $column, $value))) {
                    continue;
                }
                $changed[$column] = $value;
            }

            $key = $model !== null ? self::_existingKey($model) : null;
            foreach (ReferenceGuard::check($cls, $key, $changed, $labels['columns'], $values) as $column => $message) {
                $errors[$name . '.' . $position . '.' . $column] = $labels['list'] !== ''
                    ? self::_text('mad.form.row_invalid', ['list' => $labels['list'], 'row' => $position, 'message' => $message], 'Na lista :list, linha :row: :message')
                    : self::_text('mad.form.row_invalid_unnamed', ['row' => $position, 'message' => $message], 'Linha :row: :message');
                ReferenceGuard::logRefused(sprintf('a coluna "%s" da linha %d da lista "%s"', $column, $position, $name !== '' ? $name : $cls));
            }
        }

        return $errors;
    }

    /** A linha já tem gravado, em `$column`, exatamente este valor? (comparação de chave: texto com texto, sem conversão) */
    private static function _sameReference(\Illuminate\Database\Eloquent\Model $instance, string $column, mixed $value): bool
    {
        if (!$instance->exists) {
            return false;
        }
        $stored = $instance->getRawOriginal($column);
        if ($stored === null || $stored === '' || $value === null || $value === '') {
            // Vazio com vazio é "igual"; esvaziar não é referência a conferir.
            return $value === null || $value === '';
        }

        return is_scalar($stored) && is_scalar($value) && (string) $stored === (string) $value;
    }

    /**
     * Os rótulos com que a tela mostra uma lista e as colunas dela, para a
     * mensagem de uma linha recusada: o título da lista e o rótulo de cada
     * coluna (Lista de itens) ou de cada `<mad-col>` (Detail Form).
     *
     * Sem o nome (lista gravada à mão cujas linhas vão pela prop `:rows`), a
     * lista é a que o `loadDetailRows()` carregou com este Model e esta chave
     * estrangeira, sob este pai.
     *
     * @internal usado também por MadFieldListTrait::saveDetailItems()
     *
     * @return array{list: string, columns: array<string,string>}
     */
    public function rowLabels(?string $detailName, string $model = '', string $foreignKey = '', mixed $parentId = null): array
    {
        if (($detailName === null || $detailName === '') && $model !== '') {
            $ref = self::_handRef($model, $foreignKey);
            foreach ($this->_known as $candidate => $entry) {
                if (is_array($entry) && ($entry['w'] ?? null) === $ref && (string) ($entry['p'] ?? '') === (string) $parentId) {
                    $detailName = (string) $candidate;
                    break;
                }
            }
        }
        $detailName = (string) $detailName;

        $entry   = (array) ($this->_known[self::DECLARED]['d'][$detailName] ?? []);
        // Lista de itens da linha de um detalhe (fw#251): os rótulos estão com o detalhe.
        if (!$entry && preg_match('/^(.+)>([^>#]+)#/', $detailName, $m)) {
            $nested = $this->_known[self::DECLARED]['d'][$m[1]]['n'][$m[2]] ?? null;
            if (is_array($nested)) {
                $entry = ['t' => (array) ($nested['t'] ?? []), 'tl' => $nested['l'] ?? null];
            }
        }
        $columns = [];
        foreach ((array) ($entry['t'] ?? []) as $column => $label) {
            if (is_string($label) && $label !== '') {
                $columns[(string) $column] = $label;
            }
        }

        MadFormRegistry::fromRequest();
        foreach ((array) (MadFormRegistry::getDetailForm($detailName)['columns'] ?? []) as $column) {
            $field = is_array($column) ? (string) ($column['field'] ?? '') : '';
            $label = is_array($column) ? trim(strip_tags((string) ($column['label'] ?? ''))) : '';
            if ($field !== '' && $label !== '' && !isset($columns[$field])) {
                $columns[$field] = $label;
            }
        }

        return ['list' => is_string($entry['tl'] ?? null) ? $entry['tl'] : '', 'columns' => $columns];
    }

    /**
     * Popula, processa uploads por-linha e persiste UMA instância de detail.
     *
     * Colunas de arquivo (registradas em MadFormRegistry::registerDetailFileColumns)
     * NÃO são copiadas como escalar: o arquivo enviado em
     * $_FILES['mad_fl_files'][detail__rowId__field] é gravado no disco (path na
     * coluna, antes do save) ou como BLOB base64 (depois do save). Sem arquivo
     * novo, o valor existente é mantido (linha carregada via find()).
     *
     * @param array<string,mixed>|null $values o que a linha atribui, quando já foi calculado (_guardRowReferences)
     */
    private function _persistDetailInstance(
        object      $instance,
        string      $fk,
        mixed       $parentId,
        array       $row,
        ?callable   $hook,
        object      $mestre,
        string      $detailName,
        array       $fileColumns,
        ?array      $values = null
    ): object {
        $rowId = (string) ($row['__id'] ?? '');
        $this->_noteDiskColumns($instance, $fileColumns, true);

        // O que a linha atribui vai pelo fill(), para RESPEITAR o
        // $fillable/$guarded do model (defesa de mass-assignment): o cliente NÃO
        // grava colunas não-fillable (user_id/tenant_id/price/created_by/…) numa
        // linha de detail. Antes era atribuição direta ($instance->$k = $v), que
        // ignora o $fillable — o vetor de mass-assignment de detail-row.
        $values ??= $this->_detailRowValues($instance, $parentId, $row, $detailName, $fileColumns);
        if ($instance instanceof \Illuminate\Database\Eloquent\Model) {
            $this->_rowColumnsWithoutColumn($detailName, $instance, $values, $hook !== null);
            $this->_saveSchema ??= MadFormRegistry::fromRequest();
            $instance->fill($this->_numericEmptyNotNull($instance, $values, $this->_saveSchema));
        } else {
            foreach ($values as $k => $v) {
                $instance->$k = $v;
            }
        }
        $instance->$fk = $parentId;   // FK setada direto (pode não estar no $fillable)
        if ($hook) {
            ($hook)($instance, $mestre, $row);
        }
        // Multiunidade: a linha vai para a unidade do pai, não para a ativa
        // de quem salva (fw#483) — o que o hook pôs vale.
        \Mad\Database\ParentUnit::fill($instance, $mestre);

        // Uploads por-linha: disco ANTES do save (path na coluna); db DEPOIS (BLOB).
        $blobJobs = [];
        $grandchildCols = [];
        $cellFiles = [];   // coluna de arquivo único => [caminho gravado => impressão digital]
        $multiCells = [];  // coluna de vários arquivos => o que a célula passa a ter (_rowMultiFiles)
        foreach ($fileColumns as $field => $meta) {
            // type='files' → tabela NETO: processado APÓS o save do item (precisa do
            // id do item) e SEMPRE (mesmo sem upload novo) p/ reconciliar remoções.
            if (($meta['kind'] ?? '') === 'grandchild') {
                $grandchildCols[$field] = $meta;
                continue;
            }
            $files      = $this->_madFlFilesFor($detailName, $rowId, $field);
            $storage    = (($meta['storage'] ?? 'disk') === 'db') ? 'db' : 'disk';
            $nameColumn = $meta['nameColumn'] ?? '';
            $multi      = !empty($meta['multi']);

            // type='multifile' da Lista de itens, no disco: a lista mora na coluna
            // da linha — SEMPRE (mesmo sem upload novo), para valer a remoção
            // feita na célula. (O `<mad-file-field multiple>` do editor de um
            // Detail Form segue como antes.)
            if (($meta['kind'] ?? '') === 'multifile' && $storage === 'disk') {
                $multiCells[$field] = $this->_rowMultiFiles($instance, $detailName, $rowId, (string) $field, $meta, $files);
                continue;
            }
            if (empty($files)) {
                continue; // sem arquivo novo → mantém valor existente
            }

            if ($storage === 'db') {
                // BLOB = 1 arquivo por coluna → usa o primeiro
                $blobJobs[$field] = $files[0];
                if ($nameColumn) {
                    $instance->$nameColumn = $this->_sanitizeUploadName($files[0]['name']);
                }
                continue;
            }

            // disco
            $current = '';
            $hash    = '';
            if (!$multi) {
                $current = (string) ($instance->$field ?? '');
                // A célula não é esvaziada depois do Salvar: ela manda o
                // arquivo de novo a cada Salvar. O que esta tela JÁ gravou
                // nesta linha (mesmo conteúdo) não é troca — regravá-lo passava
                // por cima do que outra aba tivesse posto no lugar.
                $hash = self::_fileHash((string) $files[0]['tmp_name']);
                $base = $this->_fileBase(self::_cellKnownName($detailName, $field, self::_existingKey($instance) ?? ''), self::_existingKey($instance));
                if ($base !== null && $base['hash'] !== '' && $hash !== '' && hash_equals($base['hash'], $hash)) {
                    if ($current !== $base['path']) {
                        $this->warnChildRowsGone([], [self::_storedFileLabel($base['path'])]);
                    }
                    continue;
                }
            }
            $paths = [];
            foreach ($files as $file) {
                // Mesmo caminho do campo do formulário: com `public`, a pasta
                // pública e o endereço fixo (fórum #274).
                $dest = $this->_storeUpload($file['tmp_name'], $file['name'], $meta, $instance, $instance, (string) $field, $paths);   // relativo (banco)
                if ($dest !== null) {
                    $paths[] = $dest;
                }
                if (!$multi) break;
            }
            if ($paths) {
                if (!$multi) {
                    // Substituição de single-file: o arquivo antigo sai do
                    // disco quando a transação confirmar. Apagá-lo na hora
                    // deixava, num Salvar que falha depois, a linha de volta
                    // apontando para um arquivo que não existe mais.
                    $this->_discardFile($current, $instance, $field);
                    $cellFiles[$field] = [$paths[0] => $hash];
                }
                $instance->$field = $multi ? implode(',', $paths) : $paths[0];
                if ($nameColumn) {
                    $instance->$nameColumn = $this->_sanitizeUploadName($files[0]['name']);
                }
            }
        }

        $instance->save();

        // A linha passa a "ter" o arquivo que acabou de ser gravado nela (com a
        // impressão digital, para reconhecer o reenvio da célula).
        foreach ($cellFiles as $field => $stored) {
            $key = self::_existingKey($instance);
            if ($key !== null) {
                $this->_remember(self::_cellKnownName($detailName, (string) $field, $key), $key, $stored, $instance, array_keys($stored));
            }
        }
        // Coluna de vários arquivos: a célula passa a "ter" os mantidos e os
        // recém-gravados (a tela não é redesenhada depois do Salvar), e a
        // resposta conta a ela quais arquivos novos foram gravados — daí em
        // diante ela não os manda de novo.
        foreach ($multiCells as $field => $cell) {
            $key = self::_existingKey($instance);
            if ($key !== null) {
                $this->_rememberCell(self::_cellKnownName($detailName, (string) $field, $key), $key, $cell['has'], $cell['untold'], $instance);
            }
            $this->_announceSavedFiles($cell['cell'], $cell['saved'], $instance);
        }

        foreach ($blobJobs as $field => $file) {
            $content = base64_encode((string) file_get_contents($file['tmp_name']));
            $this->_saveBlobToDb($instance, $field, $content);
        }

        // type='files' → persiste os arquivos da linha na tabela NETO (após o item ter id).
        foreach ($grandchildCols as $field => $meta) {
            $this->_persistGrandchildFiles($instance, $detailName, $rowId, $field, $meta);
        }

        return $instance;
    }

    /**
     * Coluna `type="multifile"` no disco de UMA linha da Lista de itens: os
     * caminhos, por vírgula, na coluna da própria linha (fw#162).
     *
     * Mesma regra do Upload Múltiplo por vírgula (_processMultiFileUpload):
     * parte do que está na coluna AGORA (a linha lida neste Salvar), tira só o
     * arquivo que a célula MOSTROU (`$_known`, anotado pelo Blade) e que não
     * voltou entre os mantidos (`__mad_existing_files[lista__linha__coluna]`),
     * acrescenta os novos e deixa o resto onde está. Antes a coluna recebia só
     * os arquivos enviados agora: os que estavam lá saíam do registro e
     * sobravam no disco, e o X da célula não chegava ao servidor.
     *
     * A remoção só vale quando a célula mandou a lista (_cellSpoke, ou algum
     * mantido): sem ela (linha montada sem os caminhos, formulário em leitura,
     * botão com ação própria) o Salvar só acrescenta.
     *
     * Chamado ANTES de gravar a linha (atribui a coluna); o que a célula passa
     * a ter e o aviso `files_saved` são aplicados depois (_persistDetailInstance).
     *
     * @param list<array{name:string,tmp_name:string,error:int,size:int,uid:string}> $files
     * @return array{cell: string, has: list<string>, untold: array<string,string>, saved: list<array<string,mixed>>}
     */
    private function _rowMultiFiles(object $instance, string $detailName, string $rowId, string $field, array $meta, array $files): array
    {
        $cellKey = "{$detailName}__{$rowId}__{$field}";

        $posted = $_POST['__mad_existing_files'] ?? [];
        $listed = is_array($posted) && array_key_exists($cellKey, $posted);
        $kept   = $listed ? $posted[$cellKey] : [];
        $spoke  = $listed || self::_cellSpoke($cellKey);
        if (is_string($kept)) {
            $kept = [$kept];
        }
        $kept    = array_values(array_filter(array_map('strval', array_filter((array) $kept, 'is_scalar')), static fn ($v) => $v !== ''));
        $keptSet = array_fill_keys($kept, true);

        // O que está na coluna agora, na ordem em que está.
        $current = [];
        foreach (explode(',', is_scalar($instance->$field ?? null) ? (string) $instance->$field : '') as $path) {
            $path = trim($path);
            if ($path !== '' && !in_array($path, $current, true)) {
                $current[] = $path;
            }
        }
        $currentSet = array_fill_keys($current, true);

        // O que a célula mostrou. Sem esse registro: só reconcilia se o POST
        // prova que ela tinha a lista — algum caminho mantido está na coluna.
        $rowKey = self::_existingKey($instance);
        $shown  = $rowKey !== null ? $this->_knownFor(self::_cellKnownName($detailName, $field, $rowKey), $rowKey) : null;
        if ($shown === null && array_intersect($current, $kept)) {
            $shown = $currentSet;
        }
        $shown ??= [];

        $final     = [];
        $keptShown = [];   // mantidos que a célula de fato mostrou e que estão na coluna
        foreach ($current as $path) {
            if ($spoke && array_key_exists($path, $shown) && !isset($keptSet[$path])) {
                // Mostrado e removido pelo usuário. O arquivo sai do disco quando
                // a transação confirmar: se o Salvar falhar depois, a linha volta
                // a listá-lo — e ele tem de estar lá.
                $this->_discardFile($path, $instance, $field);
                continue;
            }
            $final[] = $path;
            if (array_key_exists($path, $shown)) {
                $keptShown[] = $path;
            }
        }

        // Arquivo que a célula (desatualizada) ainda mostra e que outra tela já
        // removeu: não volta para a coluna. O usuário é avisado.
        $goneFiles = [];
        foreach ($kept as $path) {
            if (!isset($currentSet[$path]) && array_key_exists($path, $shown)) {
                $goneFiles[] = self::_storedFileLabel($path);
            }
        }
        if ($goneFiles) {
            $this->warnChildRowsGone([], $goneFiles);
        }

        // Novos uploads: entram no fim da lista.
        $newPaths = [];
        $saved    = [];   // o que a célula recebe de volta (files_saved)
        [$files, $told, $untold] = $this->_cellNewFiles(self::_cellKnownName($detailName, $field, (string) $rowKey), $rowKey, $files, array_fill_keys($final, true), $kept, $spoke);
        foreach ($told as $uid => $path) {
            $newPaths[] = $path;
            $label      = self::_storedFileLabel($path);
            $saved[]    = ['uid' => (string) $uid, 'key' => $path, 'name' => $label, 'url' => self::_storedFileUrl($path, $label, $instance), 'preview' => self::_storedFilePreview($path, $instance)];
        }
        if ($files) {
            foreach ($files as $file) {
                $dest = $this->_storeUpload($file['tmp_name'], $file['name'], $meta, $instance, $instance, $field, $final);   // relativo (banco)
                if ($dest === null) {
                    continue;
                }
                if ($file['print'] !== '') {
                    $untold[$dest] = $file['print'];
                } else {
                    $newPaths[] = $dest;
                }
                if (!in_array($dest, $final, true)) {
                    $final[] = $dest;
                }
                $label   = self::_storedFileLabel($dest);
                $saved[] = ['uid' => (string) ($file['uid'] ?? ''), 'key' => $dest, 'name' => $label, 'url' => self::_storedFileUrl($dest, $label, $instance), 'preview' => self::_storedFilePreview($dest, $instance)];
            }
            $nameColumn = (string) ($meta['nameColumn'] ?? '');
            if (($newPaths || $untold) && $nameColumn !== '') {
                $instance->$nameColumn = $this->_sanitizeUploadName($files[0]['name']);
            }
        }

        // Nada mudou: a coluna não é regravada.
        if ($final !== $current) {
            $instance->$field = $final ? implode(',', $final) : null;
        }

        return ['cell' => $cellKey, 'has' => array_values(array_unique(array_merge($keptShown, $newPaths))), 'untold' => $untold, 'saved' => $saved];
    }

    /** A célula de arquivos mandou a lista do que mantém, mesmo vazia? */
    private static function _cellSpoke(string $cellKey): bool
    {
        $spoke = $_POST['__mad_cell_files'] ?? null;

        return is_array($spoke) && ($spoke[$cellKey] ?? null) === '1';
    }

    /**
     * Separa os arquivos novos de uma célula dos que ela já gravou e mandou de
     * novo. Num pedido sem os identificadores (botão com ação própria) a
     * resposta não tem como dizer à célula o que foi gravado, e ela manda o
     * arquivo outra vez: ele é reconhecido pela impressão, anotada em
     * `$_known[$known]['w']` (chave gravada => impressão).
     *
     * O que foi gravado assim e não veio neste pedido foi tirado da célula:
     * continua gravado, e a pessoa é avisada.
     *
     * @param  list<array{name:string,tmp_name:string,error:int,size:int,uid:string}> $files
     * @param  array<string,mixed> $alive chaves gravadas para a linha
     * @param  list<string>        $kept  chaves que a célula mandou como mantidas
     * @return array{0:list<array<string,mixed>>, 1:array<string,string>, 2:array<string,string>}
     *         novos; identificador => chave dos que a célula fica sabendo; chave => impressão dos que ela não fica
     */
    private function _cellNewFiles(string $known, mixed $rowKey, array $files, array $alive, array $kept, bool $spoke): array
    {
        $noted = $this->_knownFor($known, $rowKey) === null ? [] : array_intersect_key((array) ($this->_known[$known]['w'] ?? []), $alive);
        $new   = $told = $untold = [];
        foreach ($files as $file) {
            $uid   = (string) ($file['uid'] ?? '');
            $print = $noted !== [] || $uid === '' ? self::_uploadPrint((string) $file['name'], $file['tmp_name']) : '';
            $key   = array_search($print, $noted, true);
            if ($key === false) {
                $new[] = $file + ['print' => $uid === '' ? $print : ''];
                continue;
            }
            unset($noted[$key]);
            if ($uid !== '') {
                $told[$uid] = (string) $key;
            } else {
                $untold[$key] = $print;
            }
        }
        if (array_diff(array_map('strval', array_keys($noted)), $kept)) {
            $this->_filesKept[$spoke ? 'reload' : 'submit'] = true;
        }

        return [$new, $told, $untold];
    }

    /**
     * Guarda o que a célula tem depois deste Salvar: `$has` ela mostra (ou fica
     * sabendo agora); `$untold` está gravado e ela ainda o tem como novo.
     *
     * @param list<string>         $has
     * @param array<string,string> $untold
     */
    private function _rememberCell(string $known, mixed $rowKey, array $has, array $untold, object $row): void
    {
        $this->_remember($known, $rowKey, array_fill_keys($has, ''), $row);
        if ($untold && isset($this->_known[$known])) {
            $this->_known[$known]['w'] = $untold;
        }
    }

    /**
     * Persiste os arquivos de UMA célula type="files" (field-list) numa tabela
     * NETO — 1 linha por arquivo, disk (path) ou db (BLOB base64).
     *
     * Novos arquivos vêm de $_FILES['mad_fl_files'][detail__rowId__field]; os
     * mantidos vêm de $_POST['__mad_existing_files'][detail__rowId__field]
     * (chave = path no disk, "id:<n>" no db). Reconcilia: apaga (linha + arquivo
     * no disco) o neto que a célula MOSTROU (`$_known`, gravado pelo Blade ao
     * ler a tabela neta) e que não voltou entre os mantidos; depois insere os
     * novos. Só tira quando a célula mandou a lista (_cellSpoke): sem ela
     * (formulário em leitura, botão com ação própria, página aberta por uma
     * versão que não a mandava) o Salvar só acrescenta, e avisa quando dá para
     * saber que a pessoa tirou algum.
     *
     * Se o model do neto tem coluna `storage`, ela discrimina o subconjunto desta
     * coluna (permite 2 colunas — disco e banco — compartilharem a mesma tabela).
     */
    private function _persistGrandchildFiles(
        object $itemInstance,
        string $detailName,
        string $rowId,
        string $field,
        array  $meta
    ): void {
        $model      = $meta['model'] ?? '';
        $fk         = $meta['foreignKey'] ?? '';
        $pathColumn = $meta['pathColumn'] ?? '';
        if (!$model || !$fk || !$pathColumn) {
            return;
        }
        $storage    = (($meta['storage'] ?? 'disk') === 'db') ? 'db' : 'disk';
        $nameColumn = $meta['nameColumn'] ?? '';
        $itemId     = $itemInstance->{$itemInstance->getKeyName()};

        $useStorageCol = in_array('storage', (new $model())->getFillable(), true);

        // ── 1) Reconcilia existentes: mantém os de keptKeys, deleta o resto ──
        $cellKey = "{$detailName}__{$rowId}__{$field}";
        $kept = $_POST['__mad_existing_files'][$cellKey] ?? [];
        if (is_string($kept)) {
            $kept = [$kept];
        }
        $kept = array_filter(array_map('strval', (array) $kept), fn ($v) => $v !== '');

        $existingQuery = $model::where($fk, $itemId);
        if ($useStorageCol) {
            $existingQuery->where('storage', $storage);
        }
        $existing = $existingQuery->get();

        // O que esta célula mostrou (null = a tela não tem registro dela: linha
        // nova, ou tela aberta antes desta versão).
        $known = self::_cellKnownName($detailName, $field, $itemId);
        $shown = $this->_knownFor($known, $itemId);

        // Sem registro do que a célula mostrou: só reconcilia se o POST prova
        // que ela tinha a lista — alguma chave mantida é de um arquivo desta
        // linha (o navegador só conhece a chave que o servidor entregou).
        $proven = false;
        if ($shown === null) {
            foreach ($existing as $gf) {
                $gkey = ($storage === 'db') ? ('id:' . $gf->id) : (string) ($gf->$pathColumn ?? '');
                if ($gkey !== '' && in_array($gkey, $kept, true)) {
                    $proven = true;
                    break;
                }
            }
        }

        $spoke     = self::_cellSpoke($cellKey);
        $alive     = [];
        $rows      = [];   // chave => linha neta
        $keptShown = [];   // mantidos que a célula de fato mostrou
        $dropped   = [];   // caminhos das linhas excluídas aqui
        foreach ($existing as $gf) {
            $gkey = ($storage === 'db') ? ('id:' . $gf->id) : (string) ($gf->$pathColumn ?? '');
            if ($gkey === '') {
                continue;   // sem arquivo: não é um arquivo desta célula
            }
            $alive[$gkey] = true;
            $rows[$gkey]  = $gf;
            if ($shown !== null ? !array_key_exists($gkey, $shown) : !$proven) {
                continue;   // a célula nunca mostrou este arquivo
            }
            if (in_array($gkey, $kept, true) || !$spoke) {
                $keptShown[] = $gkey;
                if ($kept && !in_array($gkey, $kept, true)) {
                    $this->_filesKept['reload'] = true;
                }
                continue;
            }
            // Linha primeiro: o Model que recusa a exclusão fica com o arquivo.
            if ($gf->delete() === false) {
                $this->_filesKept['stay'] = true;
                continue;
            }
            if ($storage === 'disk') {
                // Só quando a transação confirmar: se o Salvar falhar depois, a
                // linha volta — com o arquivo dela.
                $this->_discardFile($gkey, $gf, $pathColumn);
                $dropped[$gkey] = true;
            }
        }

        // Arquivo que a célula (desatualizada) ainda mostra e que outra tela já
        // removeu: não há o que regravar. O usuário é avisado.
        $goneFiles = [];
        foreach ($kept as $gkey) {
            if ($shown !== null && array_key_exists($gkey, $shown) && !isset($alive[$gkey])) {
                $bn = $storage === 'db' ? str_replace('id:', 'arquivo_', $gkey) : basename($gkey);
                $goneFiles[] = preg_match('/^[a-f0-9]{13,16}_(.+)$/i', $bn, $m) ? $m[1] : $bn;
            }
        }
        if ($goneFiles) {
            $this->warnChildRowsGone([], $goneFiles);
        }

        // ── 2) Insere os novos uploads ──────────────────────────────────────
        $newKeys = [];
        $saved   = [];   // o que a célula recebe de volta (files_saved)
        [$files, $told, $untold] = $this->_cellNewFiles($known, $itemId, $this->_madFlFilesFor($detailName, $rowId, $field), $alive, $kept, $spoke);
        foreach ($told as $uid => $gkey) {
            $gf        = $rows[$gkey];
            $newKeys[] = $gkey;
            $label     = $nameColumn ? (string) $gf->$nameColumn : ($storage === 'db' ? 'arquivo_' . $gf->id : basename($gkey));
            $saved[]   = ['uid' => (string) $uid, 'id' => (int) $gf->id, 'key' => $gkey, 'name' => $label]
                + ($storage === 'db'
                    ? ['url' => function_exists('mad_blob_url') ? (string) mad_blob_url($model, (int) $gf->id, $pathColumn, $label) : '']
                    : ['url' => self::_storedFileUrl($gkey, $label, $gf), 'preview' => self::_storedFilePreview($gkey, $gf)]);
        }

        if (empty($files)) {
            // nada a inserir
        } elseif ($storage === 'disk') {
            foreach ($files as $file) {
                $gc   = new $model();
                $dest = $this->_storeUpload($file['tmp_name'], $file['name'], $meta, $itemInstance, $gc, $pathColumn, [], $dropped);   // relativo (banco)
                if ($dest !== null) {
                    $gc->$fk = $itemId;
                    \Mad\Database\ParentUnit::fill($gc, $itemInstance);
                    if ($useStorageCol) {
                        $gc->storage = 'disk';
                    }
                    $gc->$pathColumn = $dest;
                    if ($nameColumn) {
                        $gc->$nameColumn = $this->_sanitizeUploadName($file['name']);
                    }
                    $gc->save();
                    if ($file['print'] !== '') {
                        $untold[$dest] = $file['print'];
                    } else {
                        $newKeys[] = $dest;
                    }

                    $label   = $nameColumn ? (string) $gc->$nameColumn : basename($dest);
                    $saved[] = ['uid' => (string) ($file['uid'] ?? ''), 'id' => (int) $gc->id, 'key' => $dest, 'name' => $label, 'url' => self::_storedFileUrl($dest, $label, $gc), 'preview' => self::_storedFilePreview($dest, $gc)];
                }
            }
        } else { // db (BLOB base64)
            foreach ($files as $file) {
                $gc = new $model();
                $gc->$fk = $itemId;
                \Mad\Database\ParentUnit::fill($gc, $itemInstance);
                if ($useStorageCol) {
                    $gc->storage = 'db';
                }
                if ($nameColumn) {
                    $gc->$nameColumn = $this->_sanitizeUploadName($file['name']);
                }
                $gc->save();
                $content = base64_encode((string) file_get_contents($file['tmp_name']));
                $this->_saveBlobToDb($gc, $pathColumn, $content);
                if ($file['print'] !== '') {
                    $untold['id:' . $gc->id] = $file['print'];
                } else {
                    $newKeys[] = 'id:' . $gc->id;
                }

                $label   = $nameColumn ? (string) $gc->$nameColumn : ('arquivo_' . $gc->id);
                $saved[] = ['uid' => (string) ($file['uid'] ?? ''), 'id' => (int) $gc->id, 'key' => 'id:' . $gc->id, 'name' => $label, 'url' => function_exists('mad_blob_url') ? (string) mad_blob_url($model, (int) $gc->id, $pathColumn, $label) : ''];
            }
        }

        // A célula passa a "ter" os mantidos e os recém-gravados: a tela não é
        // redesenhada depois do Salvar, e é a resposta que conta à célula que
        // eles já estão gravados (files_saved). Daí em diante ela os manda
        // entre os mantidos — não de novo como arquivo novo, o que fazia cada
        // Salvar apagar a linha do envio anterior e criar outra, com outra chave.
        $this->_rememberCell($known, $itemId, array_merge($keptShown, $newKeys), $untold, $itemInstance);
        $this->_announceSavedFiles($cellKey, $saved, $itemInstance);
    }

    // ── Serialização para estado do componente ────────────────────────────────

    /**
     * Serializa o formulário para array (usado em _publicProps / _encryptState).
     */
    /**
     * Ops que tiram da tela a mensagem de erro dos campos que passaram neste
     * request — pelo `validate()`, ou pelas conferências do Salvar (campo sem
     * coluna, seleção em outra tabela). Uma vez só: depois de lidas, saem.
     *
     * O MadComponentHandler as põe ANTES das ops da resposta da ação: a
     * mensagem que a MESMA resposta pinta num desses campos (a conferência
     * própria da tela depois do `validate()`, uma recusa do Salvar) é a que
     * fica.
     *
     * @return list<array<string,mixed>>
     */
    public function takePassedFieldClears(): array
    {
        $ops = [];
        foreach (array_keys($this->_passedNow) as $field) {
            $ops = [...$ops, ...(new MadResponse())->clearFieldError((string) $field)->getOps()];
        }
        $this->_passedNow = [];

        return $ops;
    }

    /**
     * Uma coluna dbcombo da Lista de itens com `:filters` terminou de montar
     * (fw#378). Ver $_flFiltered.
     *
     * @internal chamado por MadRenderContext::fieldListFilteredRendered()
     */
    public function fieldListFilteredRendered(string $list, string $col, mixed $filters, ?array $options, string $token): void
    {
        $key = $list . '/' . $col;
        $this->_flFiltered[$key] = md5((string) json_encode([$filters, $options]));
        $this->_flFilteredNow[$key] = ['list' => $list, 'col' => $col, 'options' => $options, 'token' => $token];
    }

    /**
     * Ops que levam ao navegador o que mudou nas colunas com `:filters` desde
     * o HTML que ele tem (`$before` = assinaturas do estado que ele mandou).
     * A lista nova entra mantendo o valor de cada linha; o token da cascata
     * passa a carregar os filtros de agora.
     *
     * @internal chamado pelo MadComponentHandler, depois do render da ação
     *
     * @param array<string, string> $before
     * @return list<array<string, mixed>>
     */
    public function fieldListFilteredOps(array $before): array
    {
        $ops = [];
        foreach ($this->_flFilteredNow as $key => $now) {
            if (($before[$key] ?? null) === ($this->_flFiltered[$key] ?? null)) {
                continue;
            }
            if ($now['options'] !== null) {
                // Pares [valor, texto]: um mapa em JSON perde a ordem do
                // order-by quando a chave é número (o navegador ordena).
                $pairs = [];
                foreach ($now['options'] as $k => $label) {
                    $pairs[] = [(string) $k, is_scalar($label) ? (string) $label : (string) $k];
                }
                $ops[] = ['op' => 'fl_combo', 'list' => $now['list'], 'target' => $now['col'], 'options' => $pairs, 'keep' => true];
            }
            if ($now['token'] !== '') {
                $ops[] = ['op' => 'fl_dep_token', 'list' => $now['list'], 'target' => $now['col'], 'token' => $now['token']];
            }
        }
        $this->_flFilteredNow = [];

        return $ops;
    }

    /**
     * Retorna ops fl_combo pendentes (geradas por setItems('campo[]')).
     * Consumidas pelo MadComponentHandler após a action.
     */
    public function getPendingFlOps(): array
    {
        $ops = $this->_pendingFlOps;

        // Linhas/anexos que este Salvar não regravou porque outra tela já os
        // tinha removido: o usuário precisa saber, qualquer que seja a
        // resposta que o código da tela devolveu.
        if ($notice = $this->_goneNoticeOp()) {
            $ops[] = $notice;
        }

        // Anexo que a pessoa tirou e que continua gravado.
        if ($notice = $this->_filesKeptOp()) {
            $ops[] = $notice;
        }

        // O que outra aba ou outra pessoa marcou/desmarcou num checklist
        // gravado pelo código da tela, e que este Salvar não desfez.
        if ($notice = $this->_marksNoticeOp()) {
            $ops[] = $notice;
        }

        // Lista cujas linhas este Salvar não gravou (o formulário recebido a
        // descreve de outro jeito): sem isto a resposta dizia só "salvo".
        if ($notice = $this->_detailNotSavedNoticeOp()) {
            $ops[] = $notice;
        }

        // O que o usuário digitou e este Salvar não gravou (campo ou coluna de
        // lista que não é coluna da tabela).
        if ($notice = $this->_notStoredNoticeOp()) {
            $ops[] = $notice;
        }
        // Campo que um Salvar anterior recusou e que agora passou: a mensagem sai
        // (o MadComponentHandler já as tira antes, por takePassedFieldClears()).
        $ops = [...$ops, ...$this->takePassedFieldClears()];

        if ($this->_pendingFocus === null) {
            return $ops;
        }

        // Por último: o foco vem depois de valores/linhas que a ação mexeu.
        return [...$ops, ['op' => 'focus', 'name' => $this->_pendingFocus]];
    }

    /**
     * Fecho dos avisos que o formulário monta (marcas mudadas em outra aba,
     * itens já removidos), escolhido na hora de entregar a resposta: o aviso
     * é montado antes de a tela devolver as ops dela, e só então se sabe se o
     * Salvar fecha a tela. Fechando (op `close_overlay`), "Atualize a tela"
     * não leva a lugar nenhum — vale o `message_closed`, que manda abrir o
     * cadastro de novo (mesma regra da fw#224). A chave extra nunca sai.
     *
     * @param  list<array<string,mixed>> $ops
     * @return list<array<string,mixed>>
     */
    public static function settleNoticeTails(array $ops): array
    {
        // Lista que não foi gravada: o "salvo com sucesso" da tela não aparece
        // ao lado do aviso, que já diz o que foi salvo. Só a mensagem se cala: o
        // op segue na resposta, porque o navegador se guia por ele (a listagem
        // atrás da cortina que gravou e fechou relê). `unsaved` vai junto: ver
        // Mad._flashBeforeLeaving.
        if (array_filter($ops, static fn ($op): bool => is_array($op) && !empty($op['unsaved']))) {
            foreach ($ops as $i => $op) {
                if (is_array($op)) {
                    $ops[$i] = self::_muteSuccess($op);
                }
            }
            $ops = array_values(array_filter($ops));
        }

        $closes = false;
        foreach ($ops as $op) {
            if (is_array($op) && ($op['op'] ?? null) === 'close_overlay') {
                $closes = true;
                break;
            }
        }

        foreach ($ops as $i => $op) {
            if (!is_array($op) || !array_key_exists('message_closed', $op)) {
                continue;
            }
            if ($closes) {
                $op['message'] = $op['message_closed'];
            }
            unset($op['message_closed']);
            $ops[$i] = $op;
        }

        // O aviso do formulário abre ANTES da mensagem da própria tela: cada
        // diálogo abre por cima do anterior, e o aviso montado no fim cobria a
        // recusa ou o erro da mesma ação (fw#473). A chave `notice` nunca sai.
        $notices = [];
        $others  = [];
        foreach ($ops as $op) {
            if (is_array($op) && !empty($op['notice'])) {
                unset($op['notice']);
                $notices[] = $op;
            } else {
                $others[] = $op;
            }
        }
        if ($notices === []) {
            return $ops;
        }
        foreach ($others as $i => $op) {
            if (is_array($op) && ($op['op'] ?? null) === 'alert') {
                array_splice($others, $i, 0, $notices);

                return $others;
            }
        }

        return [...$others, ...$notices];
    }

    /**
     * O op sem a mensagem de sucesso PADRÃO que ele mostra: `toast()`, `alert()`,
     * o diálogo do MadMessage::success() (que é só a mensagem: sai inteiro) e a
     * mensagem dentro do formulário ("Após salvar" do Studio). A que o cliente
     * escreveu ("Nota 123 emitida"), um erro e qualquer outro op voltam como vieram.
     */
    private static function _muteSuccess(array $op): ?array
    {
        $kind    = $op['op'] ?? null;
        $content = (string) (is_scalar($op['content'] ?? null) ? $op['content'] : '');
        if ($kind === 'toast' || $kind === 'alert') {
            return ($op['type'] ?? null) === 'success' && self::_isSavedText((string) ($op['title'] ?? ''), (string) ($op['plain'] ?? $op['message'] ?? ''))
                ? $op + ['muted' => true] : $op;
        }
        if ($kind === 'script' && preg_match('/^MadDialog\.show\((\{.*\})\)$/s', $content, $m)) {
            $shown = json_decode($m[1], true);

            return ($shown['type'] ?? null) === 'success' && self::_isSavedText((string) ($shown['title'] ?? ''), (string) ($shown['message'] ?? ''))
                ? null : $op;
        }
        if ($kind === 'html' && ($op['target'] ?? null) === '#mad-form-msg' && self::_isSavedText('', $content)) {
            $op['content'] = '';
        }

        return $op;
    }

    /** O texto diz só que salvou, como o Studio o escreve em cada idioma ("Registro salvo com sucesso!", "Salvo!")? */
    private static function _isSavedText(string $title, string $text): bool
    {
        $plain = static fn (string $t): string => mb_strtolower((string) preg_replace('/^[\s¡]+|[\s.!]+$/u', '', html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $saved = '/^(?:(?:registro|record) )?(?:salvo|saved|guardado)(?: com sucesso| successfully| con éxito)?$/u';

        return preg_match($saved, $plain($text)) === 1
            && (in_array($plain($title), ['', 'sucesso', 'success', 'éxito'], true) || preg_match($saved, $plain($title)) === 1);
    }

    // ── Escopo do editor de <mad-detail-form> (mad:change no sub-form) ────────

    /**
     * Abre o escopo do editor de um detail-form: os campos do sub-form entram
     * em `$this->fields` (sobrepondo homônimos do master) só enquanto a action
     * roda. Chamado pelo MadComponentHandler quando o POST traz `mad_df_scope`.
     *
     *   <mad-numeric-field name="quantidade" mad:change="onChangeQtd" />
     *
     *   public function onChangeQtd($value): void
     *   {
     *       $qtd   = (float) $this->form->get('quantidade');  // linha em edição
     *       $preco = (float) $this->form->get('valor');
     *       $this->form->set('valor_total', $qtd * $preco);   // volta pro sub-form
     *   }
     *
     * Os valores NÃO ficam no estado: {@see endDetailScope()} restaura os campos
     * do master e converte cada `set()` em op `val` mirada no sub-form.
     *
     * @param array<string,mixed> $values campos do editor (bucket `mad_df_edit`)
     */
    public function beginDetailScope(string $detail, array $values): void
    {
        // Só os campos que o detalhe TEM (editor e grade): o bucket vem do
        // navegador, e o que entra aqui fica em `$fields` durante a ação.
        if ($this->declares()) {
            $columns = $this->_known[self::DECLARED]['d'][$detail]['c'] ?? null;
            $extra   = is_array($columns) ? array_diff_key($values, $columns) : $values;
            if ($extra) {
                $names = array_map('strval', array_keys($extra));
                sort($names);
                $this->_refused['[' . $detail . ']'] = (is_array($columns)
                    ? 'o editor do detalhe mandou campos que ele não tem: '
                    : 'a tela não tem um detalhe com este nome; campos enviados: ') . implode(', ', $names);
                $values = array_diff_key($values, $extra);
            }
            // Coluna de arquivo: só o caminho que a tela entregou (fw#533).
            foreach (array_keys((array) ($this->_known[self::DECLARED]['d'][$detail]['fc'] ?? [])) as $column) {
                if (array_key_exists($column, $values) && !$this->_cellValueTaken($detail, (string) $column, $values[$column], null)) {
                    $this->_refused['[' . $detail . ']'] = 'o editor do detalhe mandou um caminho de arquivo que a tela não entregou ('
                        . $column . '); a coluna foi esvaziada';
                    $values[$column] = '';
                }
            }
        }

        // Campo do editor que é Editor HTML: o que a ação lê já vem limpo.
        $values = $this->_cleanRowHtml($detail, $values);

        $this->_detailScope       = $detail;
        $this->_detailScopeInput  = $values;
        $this->_detailScopeBackup = $this->fields;
        $this->fields             = array_merge($this->fields, $values);
        $this->_dataCache         = null;
    }

    /**
     * Fecha o escopo do detail: emite as ops dos campos do sub-form alterados na
     * action e devolve `$this->fields` ao conteúdo do master (campo do detail
     * NUNCA vaza pro estado — homônimo do master sobreviveria ao request e seria
     * gravado errado no save).
     */
    public function endDetailScope(): void
    {
        if ($this->_detailScope === null) {
            return;
        }

        $detail  = preg_replace('/[^A-Za-z0-9_\-]/', '', $this->_detailScope);
        $entrada = $this->_detailScopeInput;
        $master  = $this->_detailScopeBackup;

        foreach ($this->fields as $field => $value) {
            if (!array_key_exists($field, $entrada)) {
                // Campo do master (ou criado pela action): segue o fluxo normal —
                // o auto-bind do handler emite o `val` no formulário principal.
                $master[$field] = $value;
                continue;
            }
            if ((string) $value === (string) $entrada[$field]) {
                continue;
            }
            $this->_pendingFlOps[] = [
                'op'      => 'val',
                'target'  => '[data-df-fields][data-df-name="' . $detail . '"] '
                           . '[name="' . preg_replace('/[^A-Za-z0-9_\-\.]/', '', (string) $field) . '"]',
                'content' => (string) $value,
            ];
        }

        $this->fields             = $master;
        $this->_dataCache         = null;
        $this->_detailScope       = null;
        $this->_detailScopeInput  = [];
        $this->_detailScopeBackup = [];
    }

    /** Nome do detail cujo editor está em escopo (null fora de mad:change do sub-form). */
    public function detailScope(): ?string
    {
        return $this->_detailScope;
    }

    public function toArray(): array
    {
        $this->_settleKeylessRows();
        $state = [
            '__mad_form_name' => $this->name,
            // "Visível para" (fórum #346): o valor do campo que o usuário não
            // vê não vai ao navegador, nem cifrado.
            // Idem para a coluna de detalhe com "Visível para" (fórum #545).
            'fields'          => $this->_withDbMarkers($this->_withoutDeniedDetailKeys($this->_withoutDenied($this->fields))),
            'items'           => $this->items,
            'placeholders'    => $this->placeholders,
            'hidden'          => $this->hidden,
            'readonly'        => $this->readonly,
            'disabled'        => $this->disabled,
        ];
        if ($this->readMode !== '') {
            $state['readMode'] = $this->readMode;
        }

        // Só quando há o que lembrar (registro carregado, linha filha, anexo):
        // o formulário de filtro ou de cadastro novo mantém o estado de sempre.
        if ($this->_known !== []) {
            $state['known'] = $this->_known;
        }
        if ($this->_flFiltered !== []) {
            $state['flf'] = $this->_flFiltered;
        }

        return $state;
    }

    /**
     * Reconstitui um MadForm a partir de um array serializado (usado em _setState).
     */
    public static function fromArray(array $data): self
    {
        $instance               = new self($data['__mad_form_name'] ?? 'form');
        $instance->fields       = $data['fields']       ?? [];
        $instance->items        = $data['items']        ?? [];
        $instance->placeholders = $data['placeholders'] ?? [];
        $instance->hidden       = $data['hidden']       ?? [];
        $instance->readonly     = $data['readonly']     ?? [];
        $instance->readMode     = ReadMode::normalize($data['readMode'] ?? '');
        $instance->disabled     = $data['disabled']     ?? [];
        $instance->_known       = is_array($data['known'] ?? null) ? $data['known'] : [];
        $instance->_markKeylessTables();
        $instance->_flFiltered  = is_array($data['flf'] ?? null) ? array_filter($data['flf'], 'is_string') : [];
        $instance->_dataCache   = null;
        return $instance;
    }

    // ── Backward compat (métodos estáticos @deprecated) ───────────────────────

    /**
     * @deprecated Use $this->form->getData() com MadForm como propriedade pública.
     *
     * Retorna os dados do componente transformados de acordo com o schema do formulário.
     * Mantido para componentes que ainda usam $_fields.
     *
     * Migração: MadForm::getDataFromComponent($this) → $this->form->getData()
     */
    public static function getDataFromComponent(MadComponent $component, string $tokenField = '__mad_form'): array
    {
        $schema = MadFormRegistry::fromRequest($tokenField);
        $state  = self::_flattenState($component->_getState());

        $result = [];
        foreach ($schema as $name => $props) {
            if (!array_key_exists($name, $state)) {
                continue;
            }
            $result[$name] = MadFormRegistry::transformField($state[$name], $props, $state);
        }

        return $result;
    }

    /**
     * @deprecated Use $this->form->fill($record) com MadForm como propriedade pública.
     *
     * Popula o componente com dados vindos do banco de dados.
     */
    public static function setData(MadComponent $component, array $data): void
    {
        $component->fill($data);
    }

    // ── Helpers privados ──────────────────────────────────────────────────────

    /**
     * Achata props escalares + entradas de arrays públicos em um único array.
     * Props escalares têm prioridade sobre entradas de arrays em caso de colisão.
     */
    private static function _flattenState(array $state): array
    {
        $flat = [];
        foreach ($state as $value) {
            if (is_array($value)) {
                // Model Eloquent serializado (envelope __mad_model): as chaves
                // internas (attributes/exists/connection) não são campos de
                // formulário — achatá-las poluiria o mapa e podia sequestrar um
                // field homônimo.
                if (MadComponent::_isModelStateEnvelope($value)) continue;
                foreach ($value as $k => $v) {
                    if (!array_key_exists($k, $flat)) {
                        $flat[$k] = $v;
                    }
                }
            }
        }
        foreach ($state as $key => $value) {
            if (!is_array($value)) {
                $flat[$key] = $value;
            }
        }
        return $flat;
    }
}