@php
    $submit = $submit ?? '';
    $class  = $class  ?? '';
    $id     = $id     ?? '';
    $attrs  = $attrs  ?? '';
    // label-gap e estilo do label (label-color/-size/-weight/-italic) do FORM
    // inteiro: viram custom properties no <form> e descem por herança para todo
    // .mad-field dentro dele. Campo com o seu próprio continua ganhando — o
    // wrapper dele é o ancestral mais próximo.
    $_labelGap  = \Mad\Support\CssUnits::length((string) ($labelGap ?? ''));
    // row-gap (fórum #243): espaço vertical entre as linhas de campos de TODO o
    // formulário. Mesma cascata do label-gap: tema < <mad-form> < Linha.
    $_rowGap    = \Mad\Support\CssUnits::length((string) ($rowGap ?? ''));
    $_formStyle = ($_labelGap !== '' ? '--mad-label-gap:' . $_labelGap . ';' : '')
        . ($_rowGap !== '' ? '--mad-form-row-gap:' . $_rowGap . ';' : '')
        . \Mad\Support\CssUnits::labelStyle($labelColor ?? '', $labelSize ?? '', $labelWeight ?? '', $labelItalic ?? false);
    $_gapStyle  = $_formStyle !== '' ? ' style="' . $_formStyle . '"' : '';
    // switch-label-position="top" (fórum #266): o texto de TODOS os switches deste
    // formulário vai acima da chave. A classe mira o CSS (mad-ui.css); o switch com
    // posição própria (right) mantém a dele.
    if (is_string($switchLabelPosition ?? null) && strtolower(trim($switchLabelPosition)) === 'top') {
        $class = trim($class . ' mad-form--switch-top');
    }
    // `read` / `read="filled"` ou `$this->form->readMode()` (fw#498): os campos
    // já saíram em rótulo e valor; a classe trava o que não conhece o modo.
    $_read = \Mad\Form\ReadMode::mode($__env);
    if ($_read !== '') {
        $class = trim($class . ' mad-form-read');
    }
    // confirm-leave (fw#632): aviso ao sair com alteração não salva — menu,
    // links, `navigate=`, voltar do navegador e fechar a aba. Prop, ou a opção
    // global MAD_CONFIRM_LEAVE para todo form com `submit`. Formulário só de
    // leitura não tem o que perder.
    $_leaveAttrs = ($_read === '' && \Mad\Support\FormConfirmLeave::forForm($confirmLeave ?? null, (string) $submit))
        ? \Mad\Support\FormConfirmLeave::attrs() : '';
    // token() é chamado APÓS o slot renderizar → todos os fields já foram registrados
    $token  = \Mad\Form\MadFormRegistry::token((string) $slot);
    // Combos de chave de relação (fórum #291 r4): troca o marcador só se houver campo `rel->campo` aqui.
    $__slotHtml = \Mad\Form\MadFormRegistry::resolveRelCombos((string) $slot, is_array($whenRel ?? null) ? $whenRel : []);
    // Lista ou anexos que ficaram em branco: os campos do slot já foram desenhados.
    $__blankNotice = (string) \Mad\Component\MadRenderContext::getForm()?->takeBlankNotice();
@endphp
<form novalidate enctype="multipart/form-data"
    @if($id)     id="{{ $id }}"                       @endif
    @if($class)  class="{{ $class }}"                 @endif
    @if($submit) data-mad-submit="{{ $submit }}"      @endif
    @if($_read)  data-read="{{ $_read }}"             @endif{!! $_leaveAttrs !!}{!! \Mad\Support\FieldAutocomplete::formAttr((string) $attrs) !!}
    {{-- $_gapStyle DEPOIS de $attrs: atributo duplicado → o HTML fica com o primeiro, então um style cru em attrs continua mandando --}}
    {!! $attrs !!}{!! $_gapStyle !!}
>
    {!! $__blankNotice !!}{!! $__slotHtml !!}
    @if($token)
        <input type="hidden" name="__mad_form" value="{{ $token }}">
    @endif
</form>
