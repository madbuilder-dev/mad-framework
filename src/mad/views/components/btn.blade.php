@props(['name' => '', 'variant' => 'secondary', 'size' => '', 'icon' => '', 'iconEnd' => '', 'href' => '', 'target' => '', 'type' => 'button', 'disabled' => false, 'loading' => false, 'block' => false, 'attrs' => '', 'class' => '', 'label' => '', 'confirm' => '', 'confirmVariant' => '', 'confirmFocus' => '', 'color' => '', 'bg' => '', 'title' => '', 'ariaLabel' => '', 'id' => '', 'ariaPressed' => '', 'ariaExpanded' => '', 'ariaControls' => '', 'ariaHaspopup' => '', 'ariaDescribedby' => '', 'permAction' => '', 'permClass' => '', 'position' => '', 'disabledHint' => '', 'denyCondition' => '', 'validate' => false, 'whenServer' => false, 'hintIcon' => false])
@php
    $disabled = !empty($disabled);
    $loading  = !empty($loading);
    $block    = !empty($block);
    $attrs    = is_scalar($attrs) || $attrs instanceof \Stringable ? (string) $attrs : '';

    // ── Atributos que o componente não declara ──────────────────────────────
    // O pipeline do MadBlade não tem `$attributes`: cada atributo da tag chega
    // como VARIÁVEL camelCase e o que o template não emite é descartado em
    // silêncio — `<mad-btn style="margin-left:auto">` saía sem o style e o
    // botão ficava no lugar errado, sem erro nem aviso. Repassa `style` e os
    // atributos HTML que fazem sentido num botão/link: `data-*`, `aria-*` (os
    // não declarados abaixo), `x-*` (Alpine), handlers `on*` e uma lista curta
    // de atributos nativos. Os declarados (@props) continuam com o tratamento
    // deles, e o que já veio em `attrs=""` vence (atributo duplicado seria
    // ignorado pelo browser).
    $_userStyle = '';
    $_passAttrs = '';
    foreach (get_defined_vars() as $_pk => $_pv) {
        if ($_pk === 'style') {
            $_userStyle = is_scalar($_pv) || $_pv instanceof \Stringable ? trim((string) $_pv) : '';
            continue;
        }
        if (! preg_match('/^(?:(?:data|aria|x)[A-Z0-9][A-Za-z0-9]*|on[a-z]{3,}|tabindex|role|form|formaction|formenctype|formmethod|formnovalidate|formtarget|autofocus|accesskey|rel|download|value|lang|dir|draggable|hidden|translate|spellcheck|popovertarget|popovertargetaction)$/', $_pk)) {
            continue;
        }
        if (in_array($_pk, ['ariaLabel', 'ariaPressed', 'ariaExpanded', 'ariaControls', 'ariaHaspopup', 'ariaDescribedby'], true)) {
            continue; // declarados: tratados no bloco de identidade mais abaixo
        }
        if ($_pv === false || $_pv === null || (! is_scalar($_pv) && ! $_pv instanceof \Stringable)) {
            continue;
        }
        $_pName = strtolower((string) preg_replace('/([a-z0-9])([A-Z])/', '$1-$2', $_pk));
        if ($_pName === 'tabindex' && $href && $disabled) {
            continue; // link desabilitado já sai com tabindex="-1"
        }
        if (preg_match('/(^|\s)' . preg_quote($_pName, '/') . '\s*=/i', $attrs)) {
            continue;
        }
        $_passAttrs .= ' ' . ($_pv === true
            ? $_pName
            : $_pName . '="' . htmlspecialchars((string) $_pv, ENT_QUOTES, 'UTF-8', false) . '"');
    }
    // Antes do `confirm`: um `onclick` escrito direto na tag também é embrulhado.
    if ($_passAttrs !== '') {
        $attrs = ltrim($_passAttrs) . ($attrs !== '' ? ' ' . $attrs : '');
    }

    // confirm="msg" — pergunta antes de executar a ação do botão.
    // O onclick do navigate/target já vem pronto (e html-escapado) em $attrs:
    // embrulhamos o JS original em vez de acrescentar um segundo onclick
    // (atributo duplicado seria ignorado pelo browser). Arrow function preserva
    // o `this` do handler inline — Mad.rowAttach(this, …) depende disso.
    $label   = (string) $label;
    $confirm = (string) $confirm;
    // Texto puro no corpo cede ao `label` (framework#446, fórum #142): os
    // geradores escrevem "Novo" no corpo e o Studio grava `label` (e mostra só
    // ele) — com os dois, o botão saía "Novo Cliente Novo". Corpo com marcação
    // (selo, ícone extra) continua ao lado do label.
    $_body = (string) ($slot ?? '');
    if ($label !== '' && strpos($_body, '<') === false) {
        $_body = '';
    }
    if ($confirm !== '') {
        $_cMsg  = json_encode($confirm, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        // Confirmar vermelho e afastado do Cancelar: ação destrutiva
        // (`variant="danger"`) ou `confirm-variant="danger"` num botão de
        // outra cor (fw#640). O foco abre no Cancelar; `confirm-focus="confirm"`
        // devolve o foco ao Confirmar, para quando confirmar é o normal.
        $_cVar    = strtolower(trim(is_scalar($confirmVariant) ? (string) $confirmVariant : ''));
        $_cDanger = in_array($_cVar !== '' ? $_cVar : strtolower((string) $variant), ['danger', 'destructive'], true);
        $_cFocus  = strtolower(trim(is_scalar($confirmFocus) ? (string) $confirmFocus : '')) === 'confirm';
        $_cParts  = array_merge($_cDanger ? ['danger:true'] : [], $_cFocus ? ['focus:"confirm"'] : []);
        $_cOpts   = $_cParts ? ', {' . implode(',', $_cParts) . '}' : '';
        if (preg_match('/\bonclick\s*=\s*"([^"]*)"/i', $attrs, $_cm)) {
            $_cJs  = 'Mad.confirm(' . $_cMsg . $_cOpts . ').then(ok => { if (ok) { '
                   . htmlspecialchars_decode($_cm[1], ENT_QUOTES) . ' } })';
            $attrs = str_replace($_cm[0], 'onclick="' . htmlspecialchars($_cJs, ENT_QUOTES) . '"', $attrs);
        } elseif (strpos($attrs, 'data-mad-click') !== false) {
            // MadWire já honra data-mad-confirm no handler de data-mad-click
            $attrs .= ' data-mad-confirm="' . htmlspecialchars($confirm, ENT_QUOTES) . '"'
                    . ($_cDanger ? ' data-mad-confirm-variant="danger"' : '')
                    . ($_cFocus ? ' data-mad-confirm-focus="confirm"' : '');
        } else {
            // submit / reset / <a href> — gate cancela o evento e re-dispara
            $attrs .= ' onclick="' . htmlspecialchars(
                'return Mad.confirmGate(event, ' . $_cMsg . $_cOpts . ')', ENT_QUOTES) . '"';
        }
    }

    // Estado runtime do MadForm (hide/show/disable aplicados no primeiro render)
    // O botão atende pelo `name` e, sem ele, pelo `id`: o painel do Studio só
    // oferece o ID, e `form->disable('btn_aprovar')` não achava o botão.
    // `hide('x')` sem escopo (vale 'field') também esconde o botão — é o que o
    // doc ensina; antes só `hide('x', 'btn')` funcionava.
    $_btnKey = trim(is_scalar($name) ? (string) $name : '');
    if ($_btnKey === '' && is_scalar($id)) {
        $_btnKey = trim((string) $id);
    }
    $_isHidden   = $_btnKey !== '' && (\Mad\Component\MadRenderContext::isHidden($_btnKey, 'btn')
                                    || \Mad\Component\MadRenderContext::isHidden($_btnKey, 'field'));
    $_isDisabled = $_btnKey !== '' && \Mad\Component\MadRenderContext::isDisabled($_btnKey);
    if ($_isDisabled) $disabled = true;

    // ── Permissão por ação (tela de Perfis) ─────────────────────────────────
    // O botão anuncia a ação que executa (mad:click / navigate / type=submit
    // dentro de um <mad-form submit>) e pergunta ao perfil antes de aparecer.
    // Sem ação anunciada, ou fora de qualquer tela, NADA muda: o gate é
    // fail-open de ponta a ponta e só uma chave explicitamente negada mexe no
    // botão. Ver \Mad\Security\ActionGuard.
    $_permAction = is_string($permAction) ? trim($permAction) : '';
    $_permMode   = 'allow';
    $_permTitle  = '';
    if ($_permAction !== '') {
        $_permComp  = \Mad\Component\MadRenderContext::getComponent();
        $_permOwner = is_string($permClass) ? trim($permClass) : '';
        if ($_permOwner === '' && $_permComp) {
            $_permOwner = get_class($_permComp);
        }
        if ($_permOwner !== '') {
            // Salvar é INCLUIR num cadastro novo e EDITAR num registro aberto —
            // e só a tela sabe qual dos dois. Sem tela, null: o guard libera.
            $_permIsNew = null;
            if ($_permComp && method_exists($_permComp, '_recordId')) {
                try {
                    $_permRid   = $_permComp->_recordId();
                    $_permIsNew = ($_permRid === null || $_permRid === '');
                } catch (\Throwable $e) {
                    $_permIsNew = null;
                }
            }
            // `@open` = navigate sem método: a tela de destino decide (#356).
            // Dono que é OUTRA tela (navigate com method, perm-class): sem
            // acesso a ela o botão sai cinza com "Sem acesso a esta tela" em
            // vez de levar ao aviso de acesso negado (#469).
            $_permOther = is_string($permClass) && trim($permClass) !== ''
                && (!$_permComp || ltrim($_permOwner, '\\') !== get_class($_permComp));
            $_permDec   = match (true) {
                $_permAction === '@open' => \Mad\Security\ActionGuard::decideOpen($_permOwner),
                $_permOther              => \Mad\Security\ActionGuard::decideNav($_permOwner, $_permAction, $_permIsNew),
                default                  => \Mad\Security\ActionGuard::decide($_permOwner, $_permAction, $_permIsNew),
            };
            $_permMode  = $_permDec['mode'];
            $_permTitle = $_permDec['title'];
        }
        // Registro aberto pela ação Visualizar (fórum #351): o botão que grava
        // nesta tela some. Navegar para outra tela continua valendo.
        if ($_permAction !== '@open' && !($_permOther ?? false) && \Mad\Form\ViewOnly::hides($_permAction)) {
            $_permMode = 'hide';
        }
    }
    // Modo "desabilitados, com dica": o botão NÃO leva `disabled`. Com ele o
    // tema (`button:disabled{pointer-events:none}`) e o `.mad-btn:disabled`
    // matavam a dica — o mouse atravessava o botão — e o teclado nem chegava
    // nele. Fica focável, com `aria-disabled` + `data-mad-deny`: o mad-ui.js
    // barra o clique (mouse, Enter, toque) e mostra a dica.
    $_permDeny = $_permMode === 'disable';
    if ($_permDeny) {
        $disabled = false;
        $title    = '';   // a dica do perfil vai na tag e vence o title do chamador
    }
    // `deny-condition="Classe::metodo"` (fw#636): regra do app sobre o registro
    // aberto na tela (o Excluir do formulário/ficha). Devolve o motivo ou null;
    // com motivo o botão fica no mesmo modo da recusa do perfil — focável,
    // `aria-disabled` + `data-mad-deny`, a dica é o motivo — e a tela anota o
    // motivo para recusar a chamada forjada. A recusa do perfil vence; botão
    // escondido não pergunta. Sem a prop, nada muda.
    $_denyCond = is_string($denyCondition) ? trim($denyCondition) : '';
    if ($_denyCond !== '' && ! $_permDeny && $_permMode !== 'hide' && ! $_isHidden) {
        // O método que o servidor vai receber é o do `data-mad-click` (o
        // navigate não passa pela tela: fica só no navegador).
        $_denyMeth = preg_match('/\bdata-mad-click\s*=\s*"\s*([A-Za-z_][A-Za-z0-9_]*)/', $attrs, $_dm) ? $_dm[1] : '';
        $_denyComp = \Mad\Component\MadRenderContext::getComponent();
        $_denyText = $_denyComp instanceof \Mad\Component\MadComponent
            ? $_denyComp->_buttonDenyReason($_denyCond, $_denyMeth)
            : '';
        if ($_denyText !== '') {
            $_permDeny  = true;
            $_permTitle = $_denyText;
            $disabled   = false;
            $title      = '';
        }
    }
    // `visible-when` decidido no SERVIDOR (decisão do dono, 26/11/2026): o
    // compilador marca `whenServer` quando a condição não lê campo editável
    // deste arquivo. Falsa com o registro aberto: o botão sai entre marcas e a
    // tela decide no fim do desenho, com o HTML inteiro — só some se nenhum
    // campo da condição for editável em lugar nenhum da tela, e aí a ação dele
    // é reavaliada na chamada. Verdadeira ou "não sei": sai como sempre.
    $_vwToken = '';
    if ($whenServer && ! $_isHidden && $_permMode !== 'hide') {
        $_vwExpr = \Mad\Form\WhenCondition::fromAttrs((string) $attrs, 'visible');
        $_vwComp = \Mad\Component\MadRenderContext::getComponent();
        if ($_vwExpr !== '' && $_vwComp instanceof \Mad\Component\MadComponent) {
            $_vwMeth = preg_match('/\bdata-mad-click\s*=\s*"\s*([A-Za-z_][A-Za-z0-9_]*)/', (string) $attrs, $_vm) ? $_vm[1] : '';
            if ($_vwComp->_buttonWhenVerdict($_vwExpr, $_vwMeth, ($_denyText ?? '') !== '') === false) {
                $_vwToken = $_vwComp->_deferWhenHide($_vwExpr, $_vwMeth);
            }
        }
    }
    // `disabled-hint`: botão desabilitado que diz POR QUÊ ("Limite do plano:
    // 2 unidades…"). Mesmo modo da ação sem permissão, acima: focável, clique
    // barrado pelo mad-ui.js e a dica aparece no hover, no foco e no toque.
    // Com `disabled` puro a dica nunca aparecia (o mouse atravessa o botão).
    // `validate` (fw#645): o `mad:click` confere antes de enviar os obrigatórios
    // (`required` e `required-when`) do formulário do botão, como o Salvar —
    // vazio segura o clique e marca o campo. Opt-in: botão que grava rascunho
    // de propósito continua indo com o campo vazio.
    $_validate = $validate === true
        || (is_scalar($validate) && ! in_array(strtolower(trim((string) $validate)), ['', 'false', '0', 'no'], true));
    $_disabledHint = is_scalar($disabledHint) ? trim((string) $disabledHint) : '';
    if ($disabled && $_disabledHint !== '' && ! $_permDeny) {
        $_permDeny  = true;
        $_permTitle = $_disabledHint;
        $disabled   = false;
        $title      = '';
    }

    // `hint-icon` (fórum #586): a Dica num ⓘ sempre à vista ao lado do botão,
    // o mesmo ⓘ dos campos (abre no mouse, no foco e no toque, pelo tooltip
    // global do mad-ui.js). Sem valor, o ⓘ mostra o `title` (a Dica do Studio)
    // e a dica sai do botão; com texto, mostra o texto e o `title` fica. O ⓘ é
    // um botão próprio, FORA do botão da ação: tocar nele não executa nada. A
    // dica da recusa (perfil, `deny-condition`, `disabled-hint`) vence: sem ⓘ.
    $_hintHtml = '';
    if (! $_permDeny && $hintIcon !== false && $hintIcon !== null) {
        $_titleText = is_scalar($title) ? trim((string) $title) : '';
        [$_hintTip, $_hintRest] = \Mad\Support\FieldHint::split($hintIcon, $_titleText);
        $_hintHtml = \Mad\Support\FieldHint::icon($_hintTip);
        if ($_hintHtml !== '' && $_hintRest === '' && $_titleText !== '') {
            // Botão só com ícone e sem aria-label: o title é o nome dele, fica.
            $_hasName = $label !== '' || trim(strip_tags($_body)) !== ''
                || (is_scalar($ariaLabel) && trim((string) $ariaLabel) !== '')
                || preg_match('/(^|\s)aria-label\s*=/i', $attrs);
            if ($_hasName) {
                $title = '';
            }
        }
    }

    // `style` da tag. Quem escreveu style em `attrs=""` continua mandando nele.
    // Link desabilitado soma a opacidade ao style do autor (um atributo só).
    $_hasAttrStyle = (bool) preg_match('/(^|\s)style\s*=/i', $attrs);
    $_styleOut = $_hasAttrStyle ? '' : $_userStyle;
    // `bg` (fórum #636): cor livre do botão, no lugar da cor da variante (que
    // segue valendo para o resto, como o Confirmar vermelho do `danger`). O
    // valor não vai para a página: o ButtonFill o lê como cor e devolve hex
    // calculado, com a tinta legível; o que não é cor some. Com `style=` em
    // `attrs=""`, as declarações entram nele (atributo repetido é ignorado).
    $fillClass = '';
    $_fill     = \Mad\Support\ButtonFill::style($bg);
    if ($_fill !== '') {
        $_fillOk = 1;
        if ($_hasAttrStyle) {
            $attrs = (string) preg_replace('/((?:^|\s)style\s*=\s*["\'])/i', '${1}' . $_fill, $attrs, 1, $_fillOk);
        } else {
            $_styleOut = $_fill . $_styleOut;
        }
        $fillClass = $_fillOk ? ' mad-btn-fill' : '';
    }
    if ($href && $disabled) {
        $_styleOut = ($_styleOut !== '' ? rtrim($_styleOut, "; \t") . ';' : '') . 'opacity:.45;pointer-events:none;';
    }

    $variantClass = "mad-btn-{$variant}";
    $sizeClass    = $size    ? " mad-btn-{$size}"  : '';
    $blockClass   = $block   ? ' mad-btn-block'    : '';
    $hiddenClass  = $_isHidden ? ' mad-hidden'     : '';
    // position="left|center|right" — lado do botão dentro do <mad-form-actions>
    // (o CSS da barra ordena pelos grupos). Fora da allowlist não sai classe.
    $posClass     = in_array($position, ['left', 'center', 'right'], true) ? " mad-pos-{$position}" : '';
    $iconSz = $size === 'sm' ? '12px' : '14px';

    // color="#a78bfa" — cor do ícone. O valor entra num atributo style, então
    // passa por allowlist: hex, rgb()/rgba(), hsl()/hsla(), var(--token) ou
    // nome CSS. Qualquer outra coisa (';', 'url(', 'expression(') é DESCARTADA
    // — sem isso o valor fecharia a declaração e injetaria CSS arbitrário.
    $_iconColor = trim((string) $color);
    if ($_iconColor !== '' && !preg_match(
        '/^(#[0-9a-f]{3,8}|(?:rgb|hsl)a?\([\d\s.,%\/]+\)|var\(--[a-z0-9-]+\)|[a-z]+)$/i',
        $_iconColor
    )) {
        $_iconColor = '';
    }
    // O escape do atributo fica com o {{ }} do Blade no ponto de uso.
    $iconStyle = "width:{$iconSz};height:{$iconSz};"
               . ($_iconColor !== '' ? "color:{$_iconColor};" : '');

    // ── identidade e nome acessível ──────────────────────────────────────────
    // O pipeline do MadBlade NÃO tem `$attributes`: o `parseParams` entrega
    // cada atributo da tag como VARIÁVEL camelCase no escopo do componente, e o
    // que o template não emitir é descartado em silêncio. Era o caso de
    // `title`, `aria-label` e `id` — um `<mad-btn icon="trash-2" title="Excluir">`
    // saía sem nome nenhum, e ícone sem nome acessível é botão que ninguém sabe
    // o que faz (nem o leitor de tela, nem quem só passa o mouse).
    //
    // Quem já escrevia o atributo dentro de `attrs=""` continua valendo: a
    // chave só entra quando NÃO está no `$attrs` (atributo duplicado seria
    // ignorado pelo browser, e o primeiro a aparecer é o do caller).
    $_extraAttrs = '';
    foreach ([
        'id'               => $id,
        'title'            => $title,
        'aria-label'       => $ariaLabel,
        'aria-pressed'     => $ariaPressed,
        'aria-expanded'    => $ariaExpanded,
        'aria-controls'    => $ariaControls,
        'aria-haspopup'    => $ariaHaspopup,
        'aria-describedby' => $ariaDescribedby,
    ] as $_aName => $_aValue) {
        if (is_array($_aValue) || is_object($_aValue)) {
            continue;
        }
        $_aValue = is_bool($_aValue) ? ($_aValue ? 'true' : '') : trim((string) $_aValue);
        if ($_aValue === '') {
            continue;
        }
        if (preg_match('/(^|\s)' . preg_quote($_aName, '/') . '\s*=/i', $attrs)) {
            continue; // o caller já escreveu este atributo em attrs=""
        }
        $_extraAttrs .= ' ' . $_aName . '="' . htmlspecialchars($_aValue, ENT_QUOTES) . '"'
            . ($_aName === 'title' ? \Mad\Support\MadTip::attr($madTipHtml ?? '') : '');
    }

    // Link externo: `{campo}` vem do registro e `target` diz onde abrir.
    $_linkAttrs = '';
    if (is_string($href) && $href !== '') {
        $_link      = \Mad\Ui\MadRecordLink::render($href, (string) $target, (string) $attrs);
        $href       = $_link['href'];
        $_linkAttrs = $_link['attrs'];
    }
@endphp
{{-- Modo "ocultos": o botão da ação sem permissão simplesmente não vai pra tela. --}}
@if($_vwToken !== '')<!--mad-vw:{{ $_vwToken }}-->@endif
@if($_permMode !== 'hide')
{{-- Com ⓘ: botão e ⓘ num invólucro, que leva a posição na barra de ações, a
     Largura total e o esconder da tela (o CSS o esconde junto com o botão). --}}
@if($_hintHtml !== '')<span class="mad-btn-hinted{{ $block ? ' mad-btn-hinted-block' : '' }}{{ $posClass }}{{ $hiddenClass }}">@endif
@if($href)
<a href="{{ $href }}"
   class="mad-btn {{ $variantClass }}{{ $sizeClass }}{{ $blockClass }}{{ $hiddenClass }}{{ $posClass }}{{ $fillClass }} {{ $class }}"
   @if($_btnKey !== '') data-mad-btn="{{ $_btnKey }}" @endif
   @if($disabled) aria-disabled="true" tabindex="-1" @endif
   @if($_styleOut !== '') style="{!! htmlspecialchars($_styleOut, ENT_QUOTES, 'UTF-8', false) !!}" @endif
   @if($_permDeny) aria-disabled="true" data-mad-deny title="{{ $_permTitle }}" @endif
   {!! $_linkAttrs !!} {!! $_extraAttrs !!} {!! $attrs !!}>
    @if($loading)<div class="mad-spinner mad-spinner-sm"></div>
    @elseif($icon)<i data-lucide="{{ $icon }}" style="{{ $iconStyle }}"></i>@endif
    @if($label !== ''){{ $label }}@endif
    {!! $_body !!}
    @if($iconEnd)<i data-lucide="{{ $iconEnd }}" style="{{ $iconStyle }}"></i>@endif
</a>
@else
<button type="{{ $type }}"
        class="mad-btn {{ $variantClass }}{{ $sizeClass }}{{ $blockClass }}{{ $hiddenClass }}{{ $posClass }}{{ $fillClass }} {{ $class }}"
        @if($_btnKey !== '') data-mad-btn="{{ $_btnKey }}" @endif
        @if($disabled) disabled @endif
        @if($_styleOut !== '') style="{!! htmlspecialchars($_styleOut, ENT_QUOTES, 'UTF-8', false) !!}" @endif
        @if($_permDeny) aria-disabled="true" data-mad-deny title="{{ $_permTitle }}" @endif
        @if($_validate) data-mad-validate @endif
        {!! $_extraAttrs !!} {!! $attrs !!}>
    @if($loading)<div class="mad-spinner mad-spinner-sm"></div>
    @elseif($icon)<i data-lucide="{{ $icon }}" style="{{ $iconStyle }}"></i>@endif
    @if($label !== ''){{ $label }}@endif
    {!! $_body !!}
    @if($iconEnd)<i data-lucide="{{ $iconEnd }}" style="{{ $iconStyle }}"></i>@endif
</button>
@endif
@if($_hintHtml !== ''){!! $_hintHtml !!}</span>@endif
@endif
@if($_vwToken !== '')<!--/mad-vw:{{ $_vwToken }}-->@endif
