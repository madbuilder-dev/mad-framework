@php
    $name       = $name       ?? '';
    $label      = $label      ?? '';
    $description = $description ?? '';
    $value      = $value      ?? '';
    $hint       = $hint       ?? '';
    $error      = $error      ?? '';
    $required   = !empty($required ?? false);
    $disabled   = !empty($disabled ?? false);
    // Somente leitura (fórum #595): `readonly` na tag e o readonly() do código
    // travam o campo como o `disabled` (antes o `readonly` era ignorado).
    $disabled   = $disabled || (!empty($readonly ?? false) && ($readonly ?? '') !== 'false')
        || (($name ?? '') !== '' && \Mad\Component\MadRenderContext::isReadonly((string) $name));
    $attrs      = $attrs      ?? '';
        $id = 'mad_' . $name . '_' . mt_rand(1000, 9999);
    $size       = \Mad\Support\CssUnits::length((string) ($size ?? ''), '96px');
    // O que foi escrito na tag (painel: Tamanho máximo / Tipos aceitos) também
    // vale no servidor; o padrão do campo continua sendo só do navegador.
    $_maxDeclared    = (string) ($maxSize ?? $max_size ?? '');
    $_acceptDeclared = trim((string) ($accept ?? ''));
    $accept     = $_acceptDeclared !== '' ? $_acceptDeclared : 'image/png,image/jpeg';
    $maxSize    = $_maxDeclared !== '' ? $_maxDeclared : '5MB';
    $btnText    = $btnText    ?? mad_t('mad.ui.change_photo');
    $btnRemove  = $btnRemove  ?? mad_t('mad.ui.remove');
    $removable  = !empty($removable ?? true);
    $storage    = $storage    ?? '';
    $folder     = $folder     ?? 'uploads';
    $nameColumn = $nameColumn ?? '';
    \Mad\Form\MadUploadPath::assertValidFolder($folder, $storage, 'mad-avatar-field name="' . $name . '"');
    $fileNameMode = $fileName ?? 'prefix';

    // Extract mad:change from attrs
    $madChangeAction = '';
    if (preg_match('/(?:mad:change|data-mad-change)\s*=\s*"([^"]+)"/', $attrs, $_m)) {
        $madChangeAction = $_m[1];
        $attrs = preg_replace('/\s*(?:mad:change|data-mad-change)\s*=\s*"[^"]*"/', '', $attrs);
    }

    if ($name && strpos($attrs, 'mad:model') === false && strpos($attrs, 'data-mad-model') === false) {
        $_ctx   = \Mad\Component\MadRenderContext::current();
        $ctxVal = array_key_exists($name, $_ctx) ? (string)$_ctx[$name] : $value;
        $value  = $ctxVal;
    }
    // storage="disk": o arquivo que este campo está MOSTRANDO — o Salvar só
    // remove o que consta aqui (ver MadForm::fileShown).
    if ($storage === 'disk' && $name) {
        \Mad\Component\MadRenderContext::fileRendered($name, $value);
    }

    // Com storage: valor é path de arquivo, converter para URL acessível
    $previewUrl = '';
    if ($value) {
        if (str_starts_with($value, 'data:') || str_starts_with($value, 'http')) {
            $previewUrl = $value;
        } elseif (mad_upload_is_file($value)) {
            $previewUrl = mad_download_url($value, null, \Mad\Component\MadRenderContext::getForm()?->fileOwnerFor((string) $name, $value));
        } elseif ($value) {
            $previewUrl = $value;
        }
    }

    $hasError = !empty($error);
    $reqStar  = $required ? ' <span class="mad-required">*</span>' : '';

    // Tamanho máximo em bytes ("2MB", "500KB", "2,5 MB"). Texto que não é um
    // tamanho cai no padrão de 5 MB — e a dica mostra o que vale de fato.
    $_declaredBytes = \Mad\Form\MadUploadRules::bytes($_maxDeclared);
    $maxBytes       = $_declaredBytes ?: \Mad\Form\MadUploadRules::bytes($maxSize) ?: 5 * 1024 * 1024;
    if ($_declaredBytes === 0 && \Mad\Form\MadUploadRules::bytes($maxSize) === 0) {
        $maxSize = '5MB';
    }

    // Hint de formatos (ex.: "PNG ou JPEG"). `image/*` (qualquer imagem) vira
    // "Imagens": tirar o "image/" deixava só o "*" na dica (fw#697).
    $acceptParts = array_values(array_unique(array_filter(array_map(function($t) {
        $t = trim($t);
        if (strtolower($t) === 'image/*') {
            return mad_t('mad.ui.accept_images');
        }
        return strtoupper(str_replace(['image/', 'application/', '+xml'], '', $t));
    }, explode(',', (string) $accept)), fn ($p) => $p !== '')));
    $acceptHint = count($acceptParts) > 1
        ? implode(', ', array_slice($acceptParts, 0, -1)) . ' ' . mad_t('mad.ui.accept_or') . ' ' . end($acceptParts)
        : ($acceptParts[0] ?? '');

    // `public` (#244): grava em _public/ com endereço fixo e sem login
    // (mad_public_url). Sem ela, o arquivo segue privado.
    $public = !empty($public ?? false) && $public !== 'false';

    \Mad\Form\MadFormRegistry::register($name, 'image', [
        'public'     => $public,
        'label'      => strip_tags($label),
        'required'   => $required,
        'fileName'   => $fileNameMode,
        'storage'    => $storage,
        'folder'     => $folder,
        'nameColumn' => $nameColumn,
        // Otimização da imagem enviada (fórum #269): dimensão máxima (px) e qualidade (1 a 100).
        // Só vale com storage="disk"; ver \\Mad\\Service\\MadImageOptimizer.
        'imageMaxDimension' => $imageMaxDimension ?? '',
        'imageQuality'      => $imageQuality ?? '',
        // Só o que a tag declarou: o servidor confere no Salvar (MadUploadRules::check).
        'accept'     => $_acceptDeclared,
        'maxBytes'   => $_declaredBytes ?: '',
        // As regras que o NAVEGADOR aplica — as da tag ou, sem elas, o padrão
        // do campo. Servem só para conferir o arquivo que ele recusou e tirou
        // do envio (`__mad_file_refused`, fw#297): o arquivo que chega continua
        // conferido só pelo que a tag declarou.
        'browserAccept'   => $accept,
        'browserMaxBytes' => $maxBytes,
        // Manda o arquivo mesmo sem `storage` (a tela é que grava): o limite de
        // envio do servidor vale para o arquivo recusado no navegador.
        'sendsFile'       => true,
    ]);

    $_jsonConfig = json_encode([
        'name'            => $name,
        'preview'         => $previewUrl,
        'maxBytes'        => $maxBytes,
        'serverMax'       => \Mad\Form\MadUploadRules::serverFileBytes(),
        'maxSizeLabel'    => $maxSize,
        'accept'          => $accept,
        'madChangeAction' => $madChangeAction,
        'removable'       => $removable,
        'storage'         => $storage,
    ] + \Mad\Support\MadStorageSpace::fieldConfig());
    $_dimStyle = \Mad\Support\CssUnits::dim($width ?? '', $maxWidth ?? '', $labelGap ?? '') . \Mad\Support\CssUnits::labelStyle($labelColor ?? '', $labelSize ?? '', $labelWeight ?? '', $labelItalic ?? false);
@endphp
@php $__rm = \Mad\Form\ReadMode::mode($__env); @endphp
@if($__rm !== '')
{{-- Formulário em leitura / modo Visualizar (fórum #351, #382): a foto, sem trocar nem remover. --}}
{!! \Mad\Form\ReadMode::fileField($__rm, ['name' => $name, 'label' => $label, 'image' => (string) $previewUrl, 'round' => true, 'style' => $_dimStyle ?? '']) !!}
@else
<div class="mad-field mad-avatar-field{{ $hasError ? ' mad-field-error' : '' }}"
     x-data="madAvatarField({{ $_jsonConfig }})"@if($_dimStyle) style="{{ $_dimStyle }}"@endif>

    {{-- Header: label + description --}}
    @if($label || $description)
        <div class="mad-avatar-field-header">
            @if($label)
                <div class="mad-label" style="margin-bottom:0;">{!! $label !!}{!! $reqStar !!}</div>
            @endif
            @if($description)
                <div class="mad-avatar-field-desc">{{ $description }}</div>
            @endif
        </div>
    @endif

    {{-- Avatar-primeiro: o círculo É o controle. Hover mostra overlay de
         câmera ("trocar"); o X de remover é uma bolinha no canto. Nada de
         card, botões nem lista de dicas — uma linha muted resume formatos. --}}
    <div class="mad-avatar-field-wrap" style="width:{{ $size }};"@if($disabled) data-disabled @endif>
        <label for="{{ $id }}_input" class="mad-avatar-field-circle"
               :class="!preview && 'is-empty'"
               style="width:{{ $size }};height:{{ $size }};@if($disabled)pointer-events:none;opacity:.5;@endif"
               title="{{ strip_tags($btnText) }}">
            <template x-if="preview">
                <img :src="preview" alt="Avatar">
            </template>
            <template x-if="!preview">
                <div class="mad-avatar-field-placeholder">
                    <i data-lucide="user"></i>
                </div>
            </template>
            <span class="mad-avatar-field-overlay" aria-hidden="true">
                <i data-lucide="camera"></i>
            </span>
        </label>
        <template x-if="preview && {{ $removable ? 'true' : 'false' }}">
            <button type="button" class="mad-avatar-field-remove"
                @click.prevent.stop="remove()" aria-label="{{ strip_tags($btnRemove) }}"
                title="{{ strip_tags($btnRemove) }}">
                <i data-lucide="x"></i>
            </button>
        </template>
    </div>
    <div class="mad-avatar-field-hint">{{ $acceptHint }}@if($acceptHint) · @endif {{ mad_t('mad.ui.max_size_lc') }} {{ $maxSize }}</div>

    {{-- Hidden file input --}}
    <input type="file" id="{{ $id }}_input" name="{{ $name }}" accept="{{ $accept }}"
        style="display:none;" @change="onSelect($event)"
        @if($disabled) disabled @endif>

    {{-- Hidden para tracking de remoção --}}
    <input type="hidden" name="__mad_file_removed[{{ $name }}]" :value="removed ? '1' : ''">

    {{-- Slot de erro SEMPRE presente (MadResponse::fieldError() escreve nele) --}}
    <div class="mad-hint mad-hint-error{{ $hasError ? ' mad-error' : '' }}" data-field-error="{{ $name }}">{{ $hasError ? $error : '' }}</div>
</div>
@endif
