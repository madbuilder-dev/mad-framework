@props(['name' => '', 'title' => '', 'icon' => '', 'size' => 'md', 'footer' => '', 'dismissible' => true, 'closeOnBackdrop' => true, 'confirmClose' => false, 'draggable' => false, 'position' => 'center', 'class' => '', 'help' => ''])
@php
    // Mesmo contrato do <mad-drawer>: `dismissible` = X e Esc;
    // `close-on-backdrop` = clique na área escurecida (desligado na tela com
    // $wrapper = MODAL e no <mad-detail-form mode="modal">).
    $dismissible     = is_bool($dismissible) ? $dismissible
        : (filter_var($dismissible, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true);
    $closeOnBackdrop = $dismissible && (is_bool($closeOnBackdrop) ? $closeOnBackdrop
        : (filter_var($closeOnBackdrop, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true));
    // `confirm-close`: igual ao <mad-drawer> (pergunta antes de fechar com
    // alteração não salva; na tela com $wrapper = MODAL vem de $confirmDiscard).
    $confirmClose = $dismissible && (is_bool($confirmClose) ? $confirmClose
        : (filter_var($confirmClose, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? false));
    $confirmCloseAttrs = $confirmClose ? \Mad\Support\OverlayConfirmClose::attrs() : '';
    // `draggable` (fórum #245): o cabeçalho vira alça e o usuário move a
    // janela (MadModalDrag, mad.js). Sem `title` não há cabeçalho: não arrasta.
    // Na tela com $wrapper = MODAL vem de `protected static bool $draggable`.
    $draggable = (bool) $title && (is_bool($draggable) ? $draggable
        : (filter_var($draggable, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? ($draggable === '')));
    // `position` (fórum #493): `top` abre a janela centralizada na horizontal e
    // colada no topo da tela. Qualquer outro valor: no centro, como sempre.
    // Na tela com $wrapper = MODAL vem de `protected static string $modalPosition`.
    $atTop = is_string($position) && strtolower(trim($position)) === 'top';
    $sizes = ['sm' => '380px', 'md' => '520px', 'lg' => '680px', 'xl' => '900px'];
    // idem drawer: `size` fora do mapa é medida livre e ia crua pro style.
    $maxW  = \Mad\Support\CssUnits::length((string) ($sizes[$size] ?? $size), $sizes['md']);
    // `icon` (fórum #621): ícone antes do título, como o do <mad-card> (Lucide
    // ou `tabler:`). Na tela com $wrapper = MODAL vem de `protected static
    // string $titleIcon`. Vazio ou fora do formato: o cabeçalho de sempre.
    $icon = is_string($icon) && preg_match('/^(tabler:)?[a-z0-9]+(?:-[a-z0-9]+)*$/', trim($icon)) ? trim($icon) : '';
    // `help`: igual ao <mad-drawer> (botão ? da Ajuda no cabeçalho da tela).
    $help = is_string($help) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $help) ? $help : '';
@endphp
<div x-data="{ open: false }"
     @madmodal.window="$event.detail.name === {!! \Mad\View\PhpLiteral::jsInAttr((string) $name) !!} && (!$event.detail.from || $event.detail.from.contains($el)) && (open = $event.detail.action === 'open')"
     x-cloak>
    {{-- data-mad-overlay*: o Esc global (MadOverlayEsc, mad.js) fecha a
         modal do TOPO por aqui — nome e se pode ser dispensada. O clique fora
         é do MadOverlayBackdrop (mad.js): só com data-mad-close-on-backdrop="1"
         e com o botão descendo E subindo na área escura. --}}
    <div class="mad-modal-overlay{{ $atTop ? ' mad-modal-overlay--top' : '' }} {{ $class }}"
         data-mad-overlay="modal" data-mad-overlay-name="{{ $name }}" data-mad-dismissible="{{ $dismissible ? '1' : '0' }}"
         data-mad-close-on-backdrop="{{ $closeOnBackdrop ? '1' : '0' }}"
         role="dialog" aria-modal="true"@if($title) aria-label="{{ $title }}"@endif{!! $confirmCloseAttrs !!}
         x-show="open"
         x-transition>
        <div class="mad-modal" style="max-width:{{ $maxW }};"@if($draggable) data-mad-draggable="1"@endif>
            @if($title)
                <div class="mad-modal-header">
                    <div class="mad-modal-title{{ $icon !== '' ? ' mad-modal-title--icon' : '' }}">@if($icon !== '')<i data-lucide="{{ $icon }}" class="mad-modal-title-icon" aria-hidden="true"></i><span>{{ $title }}</span>@else{{ $title }}@endif</div>
                    @if($help !== '')
                        <button type="button"
                                class="mad-btn mad-btn-ghost mad-btn-sm mad-btn-icon mad-overlay-help-btn"
                                data-mad-help-screen="{{ $help }}"
                                title="{{ mad_t('mad.help.screen_help') }}"
                                aria-label="{{ mad_t('mad.help.screen_help') }}">
                            <i data-lucide="circle-help" style="width:16px;height:16px;"></i>
                        </button>
                    @endif
                    @if($dismissible)
                        <button type="button"
                                class="mad-btn mad-btn-ghost mad-btn-sm mad-btn-icon"
                                @if($confirmClose)
                                @click="MadOverlayEsc.dismiss($el.closest('[data-mad-overlay]'))"
                                @else
                                @click="open = false; $dispatch('madmodal', { name: {!! \Mad\View\PhpLiteral::jsInAttr((string) $name) !!}, action: 'close' })"
                                @endif>
                            <i data-lucide="x" style="width:16px;height:16px;"></i>
                        </button>
                    @endif
                </div>
            @elseif($dismissible || $help !== '')
                {{-- Sem título (fórum #319): mesmo X flutuante do <mad-drawer>. --}}
                <div class="mad-overlay-float" data-mad-overlay-float>
                    @if($help !== '')
                        <button type="button"
                                class="mad-btn mad-btn-ghost mad-btn-sm mad-btn-icon mad-overlay-help-btn"
                                data-mad-help-screen="{{ $help }}"
                                title="{{ mad_t('mad.help.screen_help') }}"
                                aria-label="{{ mad_t('mad.help.screen_help') }}">
                            <i data-lucide="circle-help" style="width:16px;height:16px;"></i>
                        </button>
                    @endif
                    @if($dismissible)
                        <button type="button"
                                class="mad-btn mad-btn-ghost mad-btn-sm mad-btn-icon mad-overlay-float-close"
                                aria-label="{{ mad_t('mad.ui.close') }}"
                                @if($confirmClose)
                                @click="MadOverlayEsc.dismiss($el.closest('[data-mad-overlay]'))"
                                @else
                                @click="open = false; $dispatch('madmodal', { name: {!! \Mad\View\PhpLiteral::jsInAttr((string) $name) !!}, action: 'close' })"
                                @endif>
                            <i data-lucide="x" style="width:16px;height:16px;"></i>
                        </button>
                    @endif
                </div>
            @endif
            <div class="mad-modal-body">
                {!! $slot !!}
            </div>
            @if($footer)
                <div class="mad-modal-footer">{!! $footer !!}</div>
            @endif
        </div>
    </div>
</div>
