<?php

namespace Mad\Form;

use Illuminate\Database\Eloquent\Model;
use Mad\Component\MadRenderContext;
use Mad\Database\RowOwner;

/**
 * O que a tela lê sozinha de outra tabela (Lista de itens, Detail Form, Upload
 * Múltiplo e seleção com `foreign-key`) quando o registro que a preencheu é de
 * um cadastro diferente do que o Model das linhas declara. Quem responde é o
 * {@see RowOwner}.
 *
 * Sem poder ler as linhas dele, a tela mostra as do registro que ela tem aberto;
 * sem um registro aberto, o campo fica em branco, com um aviso, e o Salvar não
 * tira do banco o que ele mostrava antes.
 *
 * @internal parte do MadForm
 */
trait MadFormRowsCheck
{
    /** @var array<string,true> `items` e `files`: o que ficou em branco neste preenchimento e ainda não foi avisado */
    private array $_blankNotice = [];

    /**
     * @param array{0: ?Model, 1: bool, 2: bool} $found resposta de _findRowsParent()
     * @return array{0: ?Model, 1: bool, 2: bool}
     */
    private function _checkRowsParent(string $name, Model $row, string $foreignKey, array $found, bool $files): array
    {
        if ($found[0] === null) {
            return $found;
        }
        try {
            if ($files && $this->_pulled($found[0]) ? RowOwner::opensFiles($found[0], $row, $foreignKey) : RowOwner::opens($found[0], $row, $foreignKey)) {
                return $found;
            }
            $open = $this->_openRecord();
            if ($open !== null && RowOwner::opens($open, $row, $foreignKey)) {
                return [$open, false, isset($this->_rowsEmptied[$name]) && $this->_knownFor($name, $open->getKey()) !== null];
            }
        } catch (\Throwable) {
            // Sem resposta: em branco, como abaixo.
        }
        $this->_blankNotice[$files ? 'files' : 'items'] = true;
        $screen = MadRenderContext::getComponent();
        error_log('[MadForm] ' . ($screen !== null ? $screen::class : 'tela') . ': a lista "' . $name . '" (' . $row::class . ') ficou em branco.');

        return [null, false, false];
    }

    /**
     * O código da tela trouxe `$record` para um formulário que é de outro
     * registro? Na dúvida (a tela não tem a propriedade do registro, ou acabou de
     * abrir, ou ele não veio de um Model), não.
     */
    private function _pulled(Model $record): bool
    {
        $prop = $this->_rowsProp();
        $open = $this->_known[self::ROWS_OPEN] ?? null;
        if ($prop === null || ($prop === '' && $this->_rowsFirstDraw) || $record->getTable() === RowOwner::ANY_TABLE) {
            return false;
        }

        return $prop === '' || (string) $record->getKey() !== $prop
            || (is_array($open) && isset($open['q']) && !RowOwner::isOf($record, (string) $open['t']));
    }

    /** O registro que a propriedade da tela confirma aberto. */
    private function _openRecord(): ?Model
    {
        $open = $this->_known[self::ROWS_OPEN] ?? null;
        if (!is_array($open) || !isset($open['q']) || !is_a((string) $open['c'], Model::class, true)) {
            return null;
        }

        return RowOwner::ask(new $open['c'](), static fn (): ?Model => $open['c']::query()->whereKey($open['r'])->first());
    }

    /**
     * O aviso do que ficou em branco, uma vez por preenchimento. '' = nada a avisar.
     *
     * @internal chamado pela view do <mad-form>, com os campos já desenhados
     */
    public function takeBlankNotice(): string
    {
        $kinds = array_keys($this->_blankNotice);
        if ($kinds === []) {
            return '';
        }
        $this->_blankNotice = [];
        rsort($kinds);   // itens antes de anexos
        $text = implode(' ', array_map(static fn (string $kind): string => mad_t('mad.detail.not_loaded_' . $kind), $kinds));

        return '<div class="mad-alert mad-alert-warning mad-form-errors" role="alert" data-mad-not-loaded><div>'
            . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</div></div>';
    }
}
