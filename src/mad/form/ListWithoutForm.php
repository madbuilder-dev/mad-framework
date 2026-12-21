<?php

namespace Mad\Form;

use Mad\Component\MadRenderContext;

/**
 * `<mad-detail-form>` e `<mad-field-list>` numa Consulta (fórum #625).
 *
 * As duas listas carregam as linhas gravadas e as gravam pelo `MadForm` da
 * tela (auto-load no desenho, Salvar no envio). A Consulta gerada
 * (`@mad-view-only`, FormViewGenerator da plataforma) é um MadComponent sem
 * MadForm: a lista abria vazia ("Nenhum item adicionado" com linhas no banco)
 * e o que a pessoa adicionava sumia ao recarregar, sem aviso nenhum. Agora a
 * própria lista diz isso na tela. Nada muda no que a lista faz: só o aviso.
 *
 * Fica de fora a tela que recebe as linhas ela mesma: propriedade pública com
 * o nome da lista (o canal reativo entrega as linhas nela,
 * MadComponent::_setFieldListData) — ali o código da tela decide o que gravar.
 */
final class ListWithoutForm
{
    /** Marca do gerador na classe da Consulta. */
    private const VIEW_ONLY_TAG = '/@mad-view-only\b/';

    /**
     * A lista `$name` está numa Consulta, sem formulário que a carregue e grave?
     *
     * @param bool $read a lista já está em leitura (sem Adicionar nem formulário do item)
     */
    public static function applies(string $name, bool $read = false): bool
    {
        if ($read) {
            return false;
        }
        $component = MadRenderContext::getComponent();
        if ($component === null || MadRenderContext::getForm() !== null) {
            return false;
        }
        if ($name !== '' && property_exists($component, $name)) {
            return false;
        }

        return self::isViewOnly($component);
    }

    /** O aviso da lista, ou '' quando não se aplica. */
    public static function notice(string $name, bool $read = false): string
    {
        if (! self::applies($name, $read)) {
            return '';
        }
        $esc = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return '<div class="mad-alert mad-alert-warning mad-list-no-form" role="note" data-mad-list-no-form="' . $esc($name) . '">'
            . '<div><div class="mad-alert-title">' . $esc(mad_t('mad.detail.no_form_title')) . '</div>'
            . '<div class="mad-alert-desc">' . $esc(mad_t('mad.detail.no_form')) . '</div></div>'
            . '</div>';
    }

    private static function isViewOnly(object $component): bool
    {
        for ($ref = new \ReflectionClass($component); $ref !== false; $ref = $ref->getParentClass()) {
            $doc = $ref->getDocComment();
            if (is_string($doc) && preg_match(self::VIEW_ONLY_TAG, $doc) === 1) {
                return true;
            }
        }

        return false;
    }
}
