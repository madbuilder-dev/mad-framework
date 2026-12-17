@props(['labelGap' => '', 'labelColor' => '', 'labelSize' => '', 'labelWeight' => '', 'labelItalic' => false, 'width' => '', 'maxWidth' => '','label' => '', 'name' => '', 'accept' => '', 'camera' => '', 'multiple' => false, 'maxSize' => '', 'hint' => '', 'hintIcon' => false, 'error' => '', 'required' => false, 'disabled' => false, 'readonly' => false, 'attrs' => '', 'storage' => '', 'folder' => 'uploads', 'public' => false, 'name-column' => '', 'image-max-dimension' => '', 'image-quality' => '', 'file-name' => 'prefix', 'auto-fill-name' => '', 'compress' => false, 'max-dimension' => '', 'quality' => ''])
@php // hint-icon: a ajuda vai para um ⓘ ao lado do rótulo (sai de baixo do campo).
    [$__hintTip, $hint] = \Mad\Support\FieldHint::split($hintIcon ?? false, $hint ?? '', $label ?? '');
@endphp
@php
    $multiple   = !empty($multiple);
    $required   = !empty($required);
    $disabled   = !empty($disabled);
    // Somente leitura (fórum #595): `readonly` na tag e o readonly() do código
    // travam o campo como o `disabled` (antes o `readonly` era ignorado).
    $disabled   = $disabled || (!empty($readonly ?? false) && ($readonly ?? '') !== 'false')
        || (($name ?? '') !== '' && \Mad\Component\MadRenderContext::isReadonly((string) $name));
    $storage    = $storage ?? '';
    $folder     = $folder ?? 'uploads';
    $nameColumn = $nameColumn ?? '';
    // Valida o diretório declarado pelo dev — diretório indevido (absoluto/.. /null)
    // lança e o MadComponent mostra erro rico em tela.
    \Mad\Form\MadUploadPath::assertValidFolder($folder, $storage, 'mad-file-field name="' . $name . '"');
    $id = 'mad_' . $name . '_' . mt_rand(1000, 9999);
    $hasError   = !empty($error);
    $reqStar    = $required ? ' <span class="mad-required">*</span>' : '';
    $nameAttr   = $multiple ? $name . '[]' : $name;

    // Extract mad:change from attrs (same pattern as scanner-field)
    $madChangeAction = '';
    if (preg_match('/(?:mad:change|data-mad-change)\s*=\s*"([^"]+)"/', $attrs, $_m)) {
        $madChangeAction = $_m[1];
        $attrs = preg_replace('/\s*(?:mad:change|data-mad-change)\s*=\s*"[^"]*"/', '', $attrs);
    }

    // Tamanho máximo ("10MB", "500KB", "2,5 MB") em bytes — 0 = sem limite.
    // Vai no formulário junto com `accept`: é o servidor quem confere os dois
    // no Salvar (MadUploadRules::check); o navegador avisa antes de enviar.
    $maxBytes = \Mad\Form\MadUploadRules::bytes($maxSize ?? '');

    // `public` (#244): grava em _public/ com endereço fixo e sem login
    // (mad_public_url). Sem ela, o arquivo segue privado.
    $public = !empty($public ?? false) && $public !== 'false';

    \Mad\Form\MadFormRegistry::register($name, 'file', [
        'public'     => $public,
        'label'      => strip_tags($label),
        'required'   => $required,
        'multiple'   => $multiple,
        'accept'     => $accept,
        'maxBytes'   => $maxBytes ?: '',
        'storage'    => $storage,
        'folder'     => $folder,
        'nameColumn' => $nameColumn,
        'fileName'   => $fileName ?? 'prefix',
        // Otimização da imagem enviada (fórum #269): dimensão máxima (px) e qualidade (1 a 100).
        // Só vale com storage="disk"; ver \\Mad\\Service\\MadImageOptimizer.
        'imageMaxDimension' => $imageMaxDimension ?? '',
        'imageQuality'      => $imageQuality ?? '',
    ]);

    // Câmera no celular (fw#495): com o campo aceitando imagem, "Tirar foto"
    // abre a câmera ao lado de escolher o arquivo. Sem a prop o tema ERP mostra
    // (data-camera="auto"); `camera` liga em qualquer tema; camera="false" tira.
    $_camAttr = is_bool($camera) ? ($camera ? 'true' : 'false') : strtolower(trim((string) $camera));
    $_camOk   = $_camAttr !== 'false' && !$disabled
        && ((string) $accept === '' || (string) $accept === '*' || preg_match('#image/|\*/\*|\.(jpe?g|png|gif|webp|heic|heif|bmp)\b#i', (string) $accept));
    $_camMode = $_camOk ? ($_camAttr === '' ? 'auto' : 'on') : '';
    // Tipos aceitos em texto de gente ("Imagens", "PDF", "Imagens, PDF") —
    // nunca o `accept` cru ("image/*", ".pdf"). Traduzido em lang/<idioma>/form.php.
    $acceptHint = '';
    if (!in_array(trim((string) $accept), ['', '*', '*/*'], true)) {
        $_acceptText = \Mad\Form\MadUploadRules::acceptLabel((string) $accept);
        $acceptHint .= mb_strtoupper(mb_substr($_acceptText, 0, 1)) . mb_substr($_acceptText, 1);
    }
    if ($maxSize) $acceptHint .= ($acceptHint ? ' · ' : '') . mad_t('mad.ui.max_size_value', ['size' => (string) $maxSize]);

    // Valor existente (edição) — path do arquivo no servidor ou base64 (storage=db)
    $_ctx = \Mad\Component\MadRenderContext::current();
    $existingPath = '';
    $existingUrl  = '';
    $existingName = '';
    if ($name && array_key_exists($name, $_ctx) && !empty($_ctx[$name])) {
        $existingPath = (string) $_ctx[$name];
        $existingName = basename($existingPath);
        if (preg_match('/^[a-f0-9]{13}_(.+)$/i', $existingName, $m)) {
            $existingName = $m[1];
        }
    }
    if ($nameColumn && array_key_exists($nameColumn, $_ctx) && !empty($_ctx[$nameColumn])) {
        $existingName = (string) $_ctx[$nameColumn];
    }
    // storage="disk": o arquivo que este campo está MOSTRANDO. O Salvar só
    // remove o que consta aqui, e não regrava na coluna o caminho de quando a
    // tela abriu (ver MadForm::fileShown).
    if ($storage === 'disk' && $name) {
        \Mad\Component\MadRenderContext::fileRendered($name, $existingPath);
    }

    // Auto-extração: se storage="db" e o valor não é um file path, é base64 bruto do banco
    if ($storage === 'db' && $existingPath && strlen($existingPath) > 100 && !is_file($existingPath)) {
        $binary = base64_decode($existingPath, true);
        if ($binary !== false && strlen($binary) > 0) {
            $fileName = $existingName ?: 'arquivo';
            $folder = 'tmp/blob_cache/' . md5($name . '_' . strlen($existingPath));
            // Dois pedidos podem desenhar o mesmo campo pela primeira vez juntos:
            // quem perde a corrida do mkdir não pode derrubar a tela.
            if (!is_dir($folder) && !@mkdir($folder, 0777, true) && !is_dir($folder)) {
                throw new \RuntimeException("Não foi possível criar a pasta {$folder}");
            }
            $tmpPath = $folder . '/' . $fileName;
            file_put_contents($tmpPath, $binary);
            $existingPath = $tmpPath;

            // Injeta o path direto no MadForm (mesma técnica de MadFieldListTrait::_injectIntoForm)
            // Isso garante que o estado serializado use o path em vez do base64 gigante
            \Mad\Component\MadRenderContext::injectIntoForm($name, $tmpPath);
        }
    }

    // Dois endereços (fórum #460): o Baixar leva o nome e sempre baixa; a
    // prévia vai sem o nome e abre na tela (só PDF e imagem). Com um só, o
    // PDF da prévia era baixado em vez de aparecer no <iframe>.
    $existingPreview = '';
    if ($existingPath) {
        $_owner          = \Mad\Component\MadRenderContext::getForm()?->fileOwnerFor((string) $name, $existingPath);
        $existingUrl     = mad_download_url($existingPath, $existingName ?: null, $_owner);
        $existingPreview = mad_preview_url($existingPath, $_owner);
    }
    $fileCfgArr = [
        'existingName'    => $existingName,
        'existingUrl'     => $existingUrl,
        'fieldName'       => $name,
        'madChangeAction' => $madChangeAction,
        'autoFillName'    => $autoFillName ?? '',
        'accept'          => (string) $accept,
        'maxBytes'        => $maxBytes,
        'serverMax'       => \Mad\Form\MadUploadRules::serverFileBytes(),
        'stored'          => $storage !== '',
    ] + \Mad\Support\MadStorageSpace::fieldConfig();
    // `compress` (fw#630): a foto é reduzida no navegador antes do envio
    // (`max-dimension` px, `quality` 0 a 1). O EXIF (data, GPS) não vai junto.
    // Sem a prop, a configuração sai sem chave nova.
    $_compress = \Mad\Form\MadUploadRules::compressConfig($compress ?? false, ($maxDimension ?? '') !== '' ? $maxDimension : ($max_dimension ?? ''), $quality ?? '');
    if ($_compress !== null) {
        $fileCfgArr['compress'] = $_compress;
    }
    // Só com arquivo que abre na tela (PDF/imagem); sem ele, a configuração sai como antes.
    if ($existingPreview !== '') {
        $fileCfgArr['previewUrl'] = $existingPreview;
    }
    $fileCfg = json_encode($fileCfgArr);
    $_dimStyle = \Mad\Support\CssUnits::dim($width ?? '', $maxWidth ?? '', $labelGap ?? '') . \Mad\Support\CssUnits::labelStyle($labelColor ?? '', $labelSize ?? '', $labelWeight ?? '', $labelItalic ?? false);
@endphp
@php $__rm = \Mad\Form\ReadMode::mode($__env); @endphp
@if($__rm !== '')
{{-- Formulário em leitura / modo Visualizar (fórum #351, #382): o arquivo para ver/baixar, sem enviar, trocar, tirar foto nem remover. --}}
{!! \Mad\Form\ReadMode::fileField($__rm, ['name' => $name, 'label' => $label, 'files' => $existingPath !== '' ? [['name' => $existingName !== '' ? $existingName : basename($existingPath), 'url' => (string) ($existingUrl ?? '')]] : [], 'style' => $_dimStyle ?? '']) !!}
@else
<div class="mad-field" x-data="madFileField({{ $fileCfg }})" data-mad-upload="{{ $name }}"@if($_camMode !== '') data-camera="{{ $_camMode }}"@endif @if($_dimStyle) style="{{ $_dimStyle }}"@endif>
    @if($label)
        <label class="mad-label" for="{{ $id }}">{!! $label !!}{!! $reqStar !!}{!! \Mad\Support\FieldHint::icon($__hintTip) !!}</label>
    @else
        {!! \Mad\Support\FieldHint::iconLine($__hintTip, $reqStar) !!}
    @endif
    <div class="mad-file-wrap"
        :class="{ 'mad-file-over': dragOver, 'mad-file-error': {{ $hasError ? 'true' : 'false' }} }"
        @dragover.prevent="dragOver = true"
        @dragleave.prevent="dragOver = false"
        @drop.prevent="onDrop($event, $refs.fileInput)">
        <input
            type="file"
            id="{{ $id }}"
            name="{{ $nameAttr }}"
            class="mad-file-input"
            x-ref="fileInput"
            @if($accept)   accept="{{ $accept }}" @endif
            @if($multiple) multiple @endif
            @if($disabled) disabled @endif
            @change="onSelect($event)"
            {!! $attrs !!}
        >
        <input type="hidden" name="__mad_file_removed[{{ $name }}]" :value="removed ? '1' : ''">
        {{-- Identificador do arquivo NOVO. A resposta do Salvar o devolve quando
             o arquivo é gravado (op files_saved), e o campo passa a tratá-lo
             como o arquivo existente: sem isto ele era enviado de novo a cada
             Salvar, e o Remover não chegava ao registro. --}}
        <input type="hidden" name="__mad_new_files[{{ $name }}]" :value="(file && !file.existing && file.uid) ? file.uid : ''">
        {{-- Dropzone (sem arquivo) --}}
        <div class="mad-file-body" x-show="!file" @click="$refs.fileInput.click()" style="cursor:pointer;">
            <i data-lucide="upload-cloud" style="width:24px;height:24px;color:var(--mad-text-subtle);"></i>
            <span class="mad-file-text">
                <strong>{{ mad_t('mad.ui.click_to_upload') }}</strong> {{ mad_t('mad.ui.or_drag_here') }}
            </span>
            <span class="mad-file-text-touch"><strong>{{ mad_t('mad.field.tap_to_choose') }}</strong></span>
            @if($acceptHint)
                <span class="mad-file-hint">{{ $acceptHint }}</span>
            @endif
        </div>
        @if($_camMode !== '')
        {{-- Tirar foto (celular): outra entrada, só de imagem, com a câmera de trás;
             o arquivo passa para a entrada do campo (onCamera). Sem name: não vai no POST. --}}
        <input type="file" accept="image/*" capture="environment" class="mad-file-input" x-ref="camInput" tabindex="-1" aria-hidden="true" @change="onCamera($event)">
        <button type="button" class="mad-btn mad-btn-ghost mad-btn-sm mad-file-camera" x-show="!file" @click="$refs.camInput.click()">
            <i data-lucide="camera" style="width:15px;height:15px;"></i> {{ mad_t('mad.field.take_photo') }}
        </button>
        @endif
        {{-- Preview card (com arquivo — novo ou existente) --}}
        <div class="mad-file-card" x-show="file" x-cloak>
            {{-- Thumbnail area --}}
            <div class="mad-file-card-thumb" @click="openPreview()">
                <img x-show="file && file.isImage && file.thumb" :src="file?.thumb" class="mad-file-card-img" alt="">
                <div x-show="file && !file.isImage" class="mad-file-card-icon" :style="'background:' + (file ? file.color : '')">
                    <i :data-lucide="file ? file.icon : 'file'" x-init="$watch('file', () => $nextTick(() => $lucide($el)))"></i>
                    <span x-text="file?.ext"></span>
                </div>
            </div>
            {{-- Info --}}
            <div class="mad-file-card-body">
                <span class="mad-file-card-name" x-text="file?.name" :title="file?.name"></span>
                <span class="mad-file-card-size" x-text="file?.sizeText"></span>
            </div>
            {{-- Toolbar --}}
            <div class="mad-file-card-toolbar">
                <button type="button" @click="openPreview()" title="{{ mad_t('mad.ui.view') }}">
                    <i data-lucide="eye"></i> <span>{{ mad_t('mad.ui.view') }}</span>
                </button>
                <a x-show="file && file.existing && file.existingUrl"
                    :href="file?.existingUrl" target="_blank" download title="{{ mad_t('mad.ui.download') }}" x-cloak>
                    <i data-lucide="download"></i> <span>{{ mad_t('mad.ui.download') }}</span>
                </a>
                <button type="button" @click="$refs.fileInput.click()" title="{{ mad_t('mad.ui.replace') }}"
                    @if($disabled) disabled @endif>
                    <i data-lucide="refresh-cw"></i> <span>{{ mad_t('mad.ui.replace') }}</span>
                </button>
                <button type="button" class="mad-file-card-toolbar-danger"
                    @click="removeFile($refs.fileInput)" title="{{ mad_t('mad.ui.remove') }}"
                    @if($disabled) disabled @endif>
                    <i data-lucide="trash-2"></i> <span>{{ mad_t('mad.ui.remove') }}</span>
                </button>
            </div>
        </div>
    </div>
    {!! \Mad\Support\FieldHint::line($name, $hint, $hasError ? $error : null) !!}
</div>
{{-- Modal de preview --}}
<div x-data="madFilePreview('{{ $name }}')">
    <div class="mad-modal-overlay" x-show="open" x-transition.opacity
        @click.self="close()" style="z-index:1060;display:none;"
        x-effect="$el.style.display = open ? '' : 'none'">
        <div class="mad-modal" style="max-width:900px;" @click.stop>
            <div class="mad-modal-header">
                <div class="mad-modal-title" x-text="fname"></div>
                <button type="button" class="mad-btn mad-btn-ghost mad-btn-sm mad-btn-icon"
                    @click.stop="close()" style="pointer-events:auto;position:relative;z-index:2;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
                </button>
            </div>
            <div class="mad-modal-body" style="text-align:center;padding:12px;">
                <img x-show="ftype === 'image'" :src="src" style="max-width:100%;max-height:70vh;border-radius:8px;" alt="">
                <iframe x-show="ftype === 'pdf'" :src="src" style="width:100%;height:70vh;border:none;border-radius:8px;"></iframe>
                <div x-show="ftype === 'other'" style="padding:60px 20px;color:var(--mad-text-muted);">
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom:12px;"><path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49"/><path d="M14.084 14.158a3 3 0 0 1-4.242-4.242"/><path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143"/><path d="m2 2 20 20"/></svg>
                    <p>{{ mad_t('mad.ui.preview_unavailable') }}</p>
                    <a x-show="downloadUrl" :href="downloadUrl" target="_blank" download
                        class="mad-btn mad-btn-primary mad-btn-sm" style="margin-top:12px;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:6px;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
                        {{ mad_t('mad.ui.download_file') }}
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
@endif
