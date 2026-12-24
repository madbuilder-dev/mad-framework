<?php

namespace Mad\Form;

use Mad\Http\MadResponse;
use Mad\Ui\MadMessage;

/**
 * UploadsOfAnotherRecord — o Salvar foi recusado porque os anexos que a página
 * mostra são de um registro, a pessoa mexeu neles, e o que está sendo gravado é
 * outro registro. Ver {@see MadFormUploadList}.
 *
 * É uma MadValidationException: o `catch (MadValidationException $e) { return
 * $e->asInline(); }` que todo `onSave` gerado já tem mostra a mensagem, e o
 * `DB::transaction()` em volta desfaz o que a tela gravou antes. Sai antes de o
 * formulário gravar qualquer coisa, inclusive arquivo.
 *
 * Não é erro de um campo — não há o que corrigir nele —, por isso vai num
 * diálogo e não pintado na tela.
 */
class UploadsOfAnotherRecord extends MadValidationException
{
    /** @param string $field nome do Upload Múltiplo */
    public function __construct(string $field)
    {
        parent::__construct([$field => mad_t('mad.detail.other_record')], [$field]);
    }

    public function asInline(string $toast = self::DEFAULT_TOAST): MadResponse
    {
        return MadMessage::warning(mad_t('mad.detail.other_record_title'), mad_t('mad.detail.other_record'));
    }
}
