@props([ 'labelGap' => '', 'labelColor' => '', 'labelSize' => '', 'labelWeight' => '', 'labelItalic' => false, 'inputColor' => '', 'inputWeight' => '', 'inputItalic' => false, 'width' => '', 'maxWidth' => '', 'name' => '', 'label' => '', 'value' => null, 'format' => '', 'badge' => '', 'icon' => '', 'variant' => '', 'copyable' => false, 'expandable' => false, 'empty' => '—', 'hint' => '', 'class' => '', 'model' => '', 'display' => '', 'key' => '', 'attrs' => '', 'options' => [], 'hideEmpty' => false, 'html' => false])
@php
    $copyable   = !empty($copyable);
    $html       = !empty($html) && $html !== 'false';
    $expandable = !empty($expandable);

    // Resolve valor: prop value > MadRenderContext
    if ($value === null && $name) {
        $_ctx = \Mad\Component\MadRenderContext::current();
        $value = array_key_exists($name, $_ctx) ? $_ctx[$name] : '';
        // Caminho de relação (`divisao->subgrupo->grupo->nome`): não é coluna
        // do registro, não está no contexto — lê do registro que o formulário
        // abriu. Antes saía sempre "—" (fórum #217).
        if ($value === '' && \Mad\Form\RelationPathValue::isPath((string) $name)) {
            $_rv = \Mad\Form\RelationPathValue::fromRecord((string) $name);
            if (is_scalar($_rv) || $_rv instanceof \Stringable) {
                $value = (string) $_rv;
            }
        }
    }
    // Valor que as condições da tela leem (`visible-when` de botão/campo,
    // `compute`): o GRAVADO, antes de virar rótulo ou formato — o mesmo que
    // um campo editável daria. Vai em data-mad-display-value no contêiner, sem
    // `name`: não entra no Salvar. Sem ele a condição lia '' e "está vazio"
    // valia sempre (fórum #434). Chave de outra tabela vai como a chave do
    // registro; HTML vai como o texto que a tela mostra.
    $_whenValue = is_bool($value) ? ($value ? '1' : '0')
        : (is_array($value)
            ? implode(',', array_map(fn ($v) => is_scalar($v) ? (string) $v : '', array_filter($value, 'is_scalar')))
            : ((is_scalar($value) || $value instanceof \Stringable) ? (string) $value : ''));
    if ($html && $_whenValue !== '') {
        $_whenValue = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(\Mad\Util\MadHtmlSanitizer::sanitize($_whenValue)), ENT_QUOTES, 'UTF-8')));
    }
    // Chave de outra tabela (`model` + `display`, como no combo): mostra o
    // rótulo do registro, não o código — um valor ou vários (seleção múltipla:
    // lista, JSON ou vírgula), numa consulta só. Registro que não existe mais
    // mostra a chave; model que não carrega não derruba a tela.
    if ($model !== '' && $display !== '' && $value !== null && $value !== '' && $value !== []) {
        $_keys = \Mad\Form\MadForm::selectionKeys($value);
        if ($_keys !== []) {
            try {
                $_labels = \Mad\Form\ModelOptionsLoader::labelsFor($model, (string) $key, $display, $_keys);
            } catch (\Throwable $e) {
                $_labels = [];
                \Illuminate\Support\Facades\Log::warning('[mad-display-field] rótulo de "' . $name . '" não carregou: '
                    . \Mad\Ui\MadErrorRedactor::message($e));
            }
            $value = implode(', ', array_map(fn ($k) => $_labels[$k] ?? $k, $_keys));
        }
    }
    // Opções de um select (`:options="['ti' => 'TI']"` ou "ti:TI|rh:RH"): mostra o
    // rótulo, não o código gravado (fw#498).
    if ($options !== [] && $options !== null && $options !== '' && $value !== null && $value !== '' && empty($badge)) {
        $_opts = is_array($options) ? $options : [];
        if (is_string($options)) {
            foreach (explode('|', $options) as $_o) {
                $_p = explode(':', $_o, 2);
                $_opts[$_p[0]] = $_p[1] ?? $_p[0];
            }
        }
        $value = \Mad\Form\ReadMode::optionText($_opts, $value);
    }
    // Sim/Não: booleano sem selo (antes `true` saía "1" e `false` "—") e
    // `format="bool"` para o 0/1 do banco (fw#498).
    if (empty($badge) && (is_bool($value) || (in_array($format, ['bool', 'boolean'], true) && $value !== null && $value !== ''))) {
        $value  = \Mad\Form\ReadMode::truthy($value) ? mad_t('mad.field.yes') : mad_t('mad.field.no');
        $format = '';
    }
    // Selo de coluna boolean: `(string) false` é '' — o campo saía "—" em vez
    // do "0:danger:Inativo" do mapa. Com selo, boolean vira '1'/'0'.
    $rawValue  = (is_bool($value) && !empty($badge)) ? ($value ? '1' : '0') : (string) $value;
    $isEmpty   = ($rawValue === '' || $rawValue === null);
    // `hide-empty`: campo vazio não aparece (a ficha mostra só o preenchido).
    $hideEmpty = !empty($hideEmpty) && $hideEmpty !== 'false';
    // `compute="{valor} * {qtde}"` (fórum #203): o compilador põe a diretiva
    // `x-mad-compute` no `attrs` e a conta é feita no navegador (mad-ui.js),
    // que escreve o resultado no lugar do valor com o formato daqui: moeda
    // (prefixo do `format="money:US$"`) ou número; outro formato (data, CPF…)
    // mostra o número sem formato especial. O valor só existe no navegador:
    // o `hide-empty` não pula o campo.
    $_computeFmt = '';
    if (str_contains((string) $attrs, 'x-mad-compute=')) {
        $hideEmpty = false;
        $_cParts = explode(':', (string) $format, 2);
        $_cType  = $_cParts[0] === 'money' ? 'money' : (in_array($_cParts[0], ['number', 'numeric', 'decimal'], true) ? 'number' : '');
        [$_cDec, $_cTho] = \Mad\Support\ValueFormatter::separators();
        $_computeFmt = ' data-mad-compute-fmt="' . htmlspecialchars((string) json_encode([
            'type'   => $_cType,
            'prefix' => $_cType === 'money' ? (($_cParts[1] ?? '') ?: \Mad\Support\AppCurrency::symbol('R$')) : '',
            'gap'    => $_cType === 'money' && ($_cParts[1] ?? '') === '' && \Mad\Support\AppCurrency::isConfigured()
                ? \Mad\Support\AppCurrency::gap() : \Mad\Support\ValueFormatter::moneyGap(),
            'dec'    => $_cDec,
            'tho'    => $_cTho,
            'empty'  => (string) $empty,
        ] + ($_cType === 'money' && \Mad\Support\AppCurrency::isConfigured()
            // Casas da moeda do app (JPY: 0); sem moeda definida o JS usa 2.
            ? ['decimals' => \Mad\Support\ValueFormatter::moneyDecimals()] : []),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') . '"';
    }
    $displayHtml = '';

    if ($isEmpty) {
        $displayHtml = '<span class="mad-display-field-empty">' . htmlspecialchars($empty, ENT_QUOTES) . '</span>';
    } elseif (!empty($badge)) {
        // Badge map: "val:variant:label|val2:variant2:label2"
        $badgeMap = [];
        foreach (explode('|', $badge) as $entry) {
            $parts = explode(':', $entry, 3);
            if (count($parts) >= 2) {
                $badgeMap[$parts[0]] = [
                    'variant' => $parts[1],
                    // Rótulo no idioma do app (lang/{idioma}.json exportado pelo
                    // MadBuilder); sem rótulo mostra o valor gravado, sem traduzir.
                    'label'   => isset($parts[2]) ? \Mad\I18n\AppText::translate($parts[2]) : $parts[0],
                ];
            }
        }
        // Mesma regra do selo da grade: Sim/Não casa `1`/`true` e `0`/`false`.
        $match = \Mad\Grid\GridColumn::badgeLookup($badgeMap, is_bool($value) ? $value : $rawValue);
        if ($match) {
            $displayHtml = '<span class="mad-badge mad-badge-' . htmlspecialchars($match['variant'], ENT_QUOTES)
                         . '" style="display:inline-flex;align-items:center;gap:5px;">'
                         . '<span style="width:6px;height:6px;border-radius:50%;background:var(--mad-'
                         . htmlspecialchars($match['variant'], ENT_QUOTES) . ');flex-shrink:0;"></span>'
                         . htmlspecialchars($match['label'], ENT_QUOTES) . '</span>';
        } else {
            $displayHtml = htmlspecialchars($rawValue, ENT_QUOTES);
        }
    } elseif (!empty($format)) {
        $fmtParts = explode(':', $format, 2);
        $fmtType  = $fmtParts[0];
        $fmtParam = $fmtParts[1] ?? '';

        switch ($fmtType) {
            case 'money':
                // Sem símbolo no format: o da moeda do app (AppCurrency) ou R$.
                $prefix = $fmtParam ?: \Mad\Support\AppCurrency::symbol('R$');
                $_gap   = $fmtParam === '' && \Mad\Support\AppCurrency::isConfigured()
                    ? \Mad\Support\AppCurrency::gap($prefix) : \Mad\Support\ValueFormatter::moneyGap();
                // O campo de dinheiro manda o número cru ("1234.56"), como o
                // banco guarda; só texto no padrão brasileiro ("1.234,56") é
                // convertido. Antes "1234.56" virava R$ 123.456,00.
                $num = is_numeric($rawValue)
                    ? (float) $rawValue
                    : (float) str_replace(['.', ','], ['', '.'], $rawValue);
                [$_dec, $_tho] = \Mad\Support\ValueFormatter::separators();
                $displayHtml = htmlspecialchars($prefix, ENT_QUOTES) . $_gap
                    . number_format($num, \Mad\Support\ValueFormatter::moneyDecimals(), $_dec, $_tho);
                break;

            case 'date':
            case 'datetime':
                // Dia primeiro quando vem com barra/ponto/hífen antes do ano
                // ("05/10/2026", como o campo de data manda): o DateTime lia
                // como mês/dia e trocava os dois até o dia 12.
                $dt = null;
                if (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})(?:[ T](\d{1,2}):(\d{2})(?::(\d{2}))?)?$#', trim($rawValue), $_dm)) {
                    $dt = checkdate((int) $_dm[2], (int) $_dm[1], (int) $_dm[3])
                        ? (new \DateTime())->setDate((int) $_dm[3], (int) $_dm[2], (int) $_dm[1])
                            ->setTime((int) ($_dm[4] ?? 0), (int) ($_dm[5] ?? 0), (int) ($_dm[6] ?? 0))
                        : null;
                } else {
                    try {
                        $dt = new \DateTime($rawValue);
                    } catch (\Throwable $e) {
                        $dt = null;
                    }
                }
                $displayHtml = $dt
                    ? $dt->format(\Mad\Support\ValueFormatter::dateFormat($fmtType !== 'date'))
                    : htmlspecialchars($rawValue, ENT_QUOTES);
                break;

            case 'email':
                $safe = htmlspecialchars($rawValue, ENT_QUOTES);
                $displayHtml = '<a href="mailto:' . $safe . '">' . $safe . '</a>';
                break;

            case 'phone':
                $digits = preg_replace('/\D/', '', $rawValue);
                $safe = htmlspecialchars($rawValue, ENT_QUOTES);
                $displayHtml = '<a href="tel:+55' . $digits . '">' . $safe . '</a>';
                break;

            case 'url':
                $safe = htmlspecialchars($rawValue, ENT_QUOTES);
                $temEsquema = strpos($rawValue, '://') !== false;
                // Só endereço da web vira link; outro esquema aparece como texto.
                if ($temEsquema && !preg_match('#^\s*https?://#i', $rawValue)) {
                    $displayHtml = $safe;
                    break;
                }
                $href = $temEsquema ? $safe : 'https://' . $safe;
                $displayLabel = preg_replace('#^https?://(www\.)?#', '', $rawValue);
                $displayHtml = '<a href="' . $href . '" target="_blank" rel="noopener">'
                             . htmlspecialchars($displayLabel, ENT_QUOTES) . '</a>';
                break;

            case 'cpf':
                $d = preg_replace('/\D/', '', $rawValue);
                if (strlen($d) === 11) {
                    $displayHtml = substr($d,0,3) . '.' . substr($d,3,3) . '.' . substr($d,6,3) . '-' . substr($d,9,2);
                } else {
                    $displayHtml = htmlspecialchars($rawValue, ENT_QUOTES);
                }
                break;

            case 'cnpj':
                // sanitize preserva LETRAS: o CNPJ alfanumerico da Receita
                // (julho/2026) caia no else e era exibido cru, sem mascara.
                $d = \Mad\Support\MadCnpj::sanitize($rawValue);
                if (strlen($d) === 14) {
                    $displayHtml = \Mad\Support\MadCnpj::format($d);
                } else {
                    $displayHtml = htmlspecialchars($rawValue, ENT_QUOTES);
                }
                break;

            default:
                $displayHtml = htmlspecialchars($rawValue, ENT_QUOTES);
        }
    } elseif ($html) {
        // `html`: valor gravado pelo editor rico (descrição, observação) sai
        // formatado, passando pela mesma limpeza do <mad-html-editor-field>
        // (sem script, evento on*, javascript: etc.).
        $displayHtml = '<div class="mad-display-field-html">' . \Mad\Util\MadHtmlSanitizer::sanitize($rawValue) . '</div>';
    } else {
        $displayHtml = nl2br(htmlspecialchars($rawValue, ENT_QUOTES));
    }

    $variantClass = $variant ? ' mad-display-field-' . $variant : '';
    $_plain  = $html ? trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($rawValue), ENT_QUOTES, 'UTF-8'))) : $rawValue;
    $copyVal = htmlspecialchars($_plain, ENT_QUOTES);
    $_dimStyle = \Mad\Support\CssUnits::dim($width ?? '', $maxWidth ?? '', $labelGap ?? '') . \Mad\Support\CssUnits::labelStyle($labelColor ?? '', $labelSize ?? '', $labelWeight ?? '', $labelItalic ?? false) . \Mad\Support\CssUnits::inputStyle('', $inputColor ?? '', $inputWeight ?? '', $inputItalic ?? false);
@endphp
@if($hideEmpty && $isEmpty)
<div class="mad-field-read-skip" hidden></div>
@else
<div class="mad-display-field {{ $class }}"@if($_dimStyle) style="{{ $_dimStyle }}"@endif @if($name !== '' && $name !== null) data-mad-display-name="{{ $name }}" data-mad-display-value="{{ $_whenValue }}"@endif {!! $attrs !!}{!! $_computeFmt !!}>
    @if($label)
    <div class="mad-display-field-header">
        @if($icon)
            <i data-lucide="{{ $icon }}" class="mad-display-field-icon"></i>
        @endif
        <span class="mad-display-field-label">{!! $label !!}</span>
        @if($copyable && !$isEmpty)
            <button type="button" class="mad-display-field-copy" title="{{ mad_t('mad.ui.copy') }}"
                onclick="navigator.clipboard.writeText('{{ $copyVal }}');var _b=this;_b.classList.add('mad-display-field-copied');setTimeout(function(){_b.classList.remove('mad-display-field-copied')},1500)">
                <i data-lucide="copy" style="width:12px;height:12px;"></i>
            </button>
        @endif
    </div>
    @endif
    @if($expandable && !$isEmpty && mb_strlen($_plain) > 200)
        <div x-data="{ expanded: false }">
            <div class="mad-display-field-value{{ $variantClass }}"
                 :class="expanded ? '' : 'mad-display-field-clamped'">
                {!! $displayHtml !!}
            </div>
            <button type="button" class="mad-display-field-toggle" @click="expanded = !expanded"
                x-text="expanded ? 'ver menos' : 'ver mais'"></button>
        </div>
    @else
        <div class="mad-display-field-value{{ $variantClass }}">
            {!! $displayHtml !!}
        </div>
    @endif
    @if($hint)
        {!! \Mad\Support\FieldHint::display($hint) !!}
    @endif
</div>
@endif
