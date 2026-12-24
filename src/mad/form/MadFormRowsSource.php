<?php

namespace Mad\Form;

use Illuminate\Database\Eloquent\Model;
use Mad\Component\MadRenderContext;
use Mad\Database\RowOwner;

/**
 * De que registro são as linhas que a tela lê sozinha de outra tabela (Lista de
 * itens, Detail Form, Upload Múltiplo e seleção com `foreign-key`), quando o
 * formulário é preenchido com registros de mais de uma tabela. A conferência do
 * registro escolhido é a {@see MadFormRowsCheck}.
 *
 * No estado cifrado (`$_known`):
 *
 *   - `@open`: o registro que a tela tem aberto. `c` classe, `t` tabela, `r`
 *     chave; `q` = a chave é a da propriedade da tela (`recordId`...), e só
 *     assim ele vale no pedido seguinte;
 *   - `@stored`: `e` = o último registro que o formulário gravou em cada tabela,
 *     `tabela => [classe, chave]`.
 *
 * @internal parte do MadForm
 */
trait MadFormRowsSource
{
    /** @var list<Model> registros que o código passou ao fill() neste pedido, em ordem */
    private array $_filledModels = [];

    /** O formulário ainda não tinha sido desenhado quando o código o preencheu. */
    private bool $_rowsFirstDraw = false;

    /** @var array<string, array{0: ?Model, 1: bool, 2: bool}> resposta de _rowsParent() neste pedido */
    private array $_rowsParents = [];

    /** @var array<string,true> listas que o navegador mandou sem linha nenhuma neste pedido */
    private array $_rowsEmptied = [];

    /**
     * O que o formulário sabia de cada campo antes de o desenho em curso ler as
     * linhas dele (null = nada). Não serializado.
     *
     * @var array<string, array<string,mixed>|null>
     */
    private array $_beforeDraw = [];

    /** @var array<string,true> campos cuja anotação `up` é do desenho em curso. Não serializado. */
    private array $_uploadsNoted = [];

    // ── O desenho que não chega ao navegador ────────────────────────────────

    /** O desenho em curso vai mudar o que o formulário sabe de `$name`. */
    private function _drawing(string $name): void
    {
        if (!array_key_exists($name, $this->_beforeDraw)) {
            $this->_beforeDraw[$name] = $this->_known[$name] ?? null;
        }
    }

    /**
     * O HTML deste desenho não foi para o navegador: o que o formulário sabe de
     * cada campo volta a ser o que a tela mostra. O contrário do
     * renderDelivered().
     *
     * @internal chamado por MadComponent::_renderDiscarded()
     *
     * @param array<string,true> $sent campos que a resposta troca sem redesenhar a tela
     * @param string             $html trechos de HTML que ela leva
     */
    public function renderDiscarded(array $sent, string $html): void
    {
        $sent += self::_boundIn($html)['lists'];
        foreach ($this->_beforeDraw as $name => $entry) {
            if (isset($sent[$name])) {
                continue;
            }
            if ($entry === null) {
                unset($this->_known[$name]);
            } else {
                $this->_known[$name] = $entry;
            }
        }
        foreach ($this->_uploadsNoted as $name => $_) {
            unset($this->_known[self::DECLARED]['up'][$name]);
        }
        $this->_beforeDraw = $this->_uploadsNoted = [];
    }

    // ── Quem é o pai ────────────────────────────────────────────────────────

    /** O fill() recebeu `$object` (null = uma lista de valores). */
    private function _rowsFilled(?object $object): void
    {
        $this->_rowsParents   = [];
        $this->_blankNotice   = [];
        $this->_rowsFirstDraw = !isset($this->_known[self::DECLARED]);
        if ($object instanceof Model) {
            $this->_filledModels[] = $object;
        } elseif ($object !== null) {
            $this->_filledModels = [];
        }
    }

    /**
     * O registro cujas linhas a lista `$name` lê. Sem registro (null), ela fica
     * em branco. `$noted` é o que o formulário guarda, quando nenhum o
     * preencheu neste pedido.
     *
     * @return array{0: ?Model, 1: bool, 2: bool} [registro, false, a pessoa tirou todas as linhas dele?]
     */
    private function _rowsParent(string $name, Model $row, string $foreignKey, bool $files = false, ?Model $noted = null): array
    {
        $id = $name . '|' . $row::class . '|' . $foreignKey;

        return $this->_rowsParents[$id] ??= $this->_checkRowsParent($name, $row, $foreignKey, $noted !== null ? [$noted, false, false] : $this->_findRowsParent(), $files);
    }

    /** @return array{0: ?Model, 1: bool, 2: bool} */
    private function _findRowsParent(): array
    {
        $prop = $this->_rowsProp();
        $open = $this->_known[self::ROWS_OPEN] ?? null;
        if (!is_array($open) || !isset($open['q']) || (string) $open['r'] !== $prop) {
            $open = $this->_savedAsOpen($prop);
        }
        foreach ($prop !== null && $prop !== '' ? $this->_filledModels : [] as $record) {
            $key   = self::_existingKey($record);
            $table = RowOwner::tableOf($record) ?? RowOwner::name($record->getTable());
            if ((string) $key === $prop && ($open === null || $open['t'] === $table)) {
                $open = ['p' => '', 'k' => [], 'c' => $record::class, 't' => $table, 'r' => $key, 'q' => 1];
            }
        }
        // Só passa ao pedido seguinte o que a propriedade confirma: sem ela, a
        // tela pode abrir outro registro sem que se perceba.
        if ($open !== null) {
            $this->_known[self::ROWS_OPEN] = $open;
        } else {
            unset($this->_known[self::ROWS_OPEN]);
        }

        return [$this->_sourceRecord instanceof Model ? $this->_sourceRecord : null, false, false];
    }

    /**
     * O cadastro novo que o formulário gravou é o registro da tela quando a
     * chave dele é a da propriedade, e nenhum outro gravado tem a mesma.
     *
     * @return array<string,mixed>|null
     */
    private function _savedAsOpen(?string $prop): ?array
    {
        $found = [];
        foreach ($prop !== null && $prop !== '' ? (array) ($this->_known[self::ROWS_SAVED]['e'] ?? []) : [] as $table => [$class, $key]) {
            if ((string) $key === $prop) {
                $found[] = ['p' => '', 'k' => [], 'c' => $class, 't' => (string) $table, 'r' => $key, 'q' => 1];
            }
        }

        return count($found) === 1 ? $found[0] : null;
    }

    /** O formulário gravou `$record`. */
    private function _noteRowsSaved(object $record): void
    {
        $key = self::_existingKey($record);
        if ($key !== null) {
            $this->_known[self::ROWS_SAVED] ??= ['p' => '', 'k' => []];
            $this->_known[self::ROWS_SAVED]['e'][RowOwner::name($record->getTable())] = [$record::class, $key];
        }
    }

    /** A propriedade do registro na tela: '' = vazia, null = a tela não a tem. */
    private function _rowsProp(): ?string
    {
        $component = MadRenderContext::getComponent();

        return $component !== null && method_exists($component, '_recordProp') ? $component->_recordProp() : null;
    }

    private function _rowModel(string $model): ?Model
    {
        try {
            $class = ModelOptionsLoader::resolveModelClass($model);
            $row   = $class ? new $class() : null;

            return $row instanceof Model ? $row : null;
        } catch (\Throwable) {
            return null;
        }
    }

    // ── Seleção em outra tabela ─────────────────────────────────────────────

    /**
     * O registro cujas marcas a seleção `$name`, gravada em outra tabela,
     * mostra, quando a tela não guarda a chave numa propriedade. Null = nenhuma.
     *
     * @internal chamado por MadRenderContext
     */
    public function selectionParentKey(string $name, string $model, string $foreignKey, int|string $current): int|string|null
    {
        if (!$this->_sourceRecord instanceof Model || $this->_filledModels === [] || $foreignKey === '') {
            return $current;
        }
        $row = $this->_rowModel($model);

        return $row === null ? $current : ($this->_rowsParent($name, $row, $foreignKey)[0]?->getKey());
    }

    /**
     * O framework deixou a seleção `$name` em branco: o Salvar não tira do banco
     * as marcas que a tela mostrava antes.
     *
     * @internal chamado por MadRenderContext
     */
    public function selectionLeftBlank(string $name): void
    {
        foreach ($this->_rowsParents as $id => [$parent]) {
            if ($parent === null && str_starts_with($id, $name . '|')) {
                unset($this->_known[$name]);
            }
        }
    }

    // ── Upload Múltiplo em outra tabela ─────────────────────────────────────

    /**
     * O registro cujos anexos o campo mostra, quando não é o que preencheu o
     * formulário. False = é ele, ou o que o formulário já sabia; null = nenhum.
     */
    private function _uploadsParent(string $name, string $model, string $foreignKey): int|string|false|null
    {
        $row = $model !== '' && $foreignKey !== '' ? $this->_rowModel($model) : null;
        if ($row === null) {
            return false;
        }
        $source = $this->_sourceRecord;
        // `up`: o registro que o formulário tinha quando o campo foi desenhado
        // com os anexos de outro, e `[chave, tabela, propriedade]` dele (null =
        // o campo ficou em branco).
        $noted = $this->_known[self::DECLARED]['up'][$name] ?? null;
        $at    = $this->_uploadsAt();
        if ($source instanceof Model && $this->_filledModels !== []) {
            $parent = $this->_rowsParent($name, $row, $foreignKey, true)[0];
            if ($parent === $source) {
                unset($this->_known[self::DECLARED]['up'][$name]);

                return false;
            }
            $this->_noteUploadsParent($name, $at, $parent);

            return $parent?->getKey();
        }
        if ($source !== null || $noted === null || $noted[0] !== $at || !array_key_exists(2, $noted)) {
            return false;
        }
        if (($noted[2][2] ?? null) !== (string) $this->_rowsProp()) {
            return null;
        }
        $open = $this->_openRecord();

        // O registro aberto que não se acha mais passa pela conferência de novo.
        return $open !== null && (string) $open->getKey() === (string) $noted[2][0] ? $noted[2][0] : false;
    }

    private function _noteUploadsParent(string $name, string $at, ?Model $parent): void
    {
        $this->_openDeclared();
        $this->_uploadsNoted[$name] = true;
        $this->_known[self::DECLARED]['up'][$name] = [$at, false, $parent === null ? null : [$parent->getKey(), self::_recordHome($parent), (string) $this->_rowsProp()]];
    }

    /**
     * O registro de que o formulário guarda a chave, quando nenhum o preencheu
     * neste pedido: passa pela mesma conferência do que preenche.
     *
     * @param array{0: int|string|null, 1: string} $noted chave e impressão
     * @param string $class Model dele ('' = não se sabe)
     * @param string $table tabela dele ('' = o formulário não a guarda mais; ANY_TABLE = não veio de um Model)
     * @return array{0: int|string|null, 1: string}
     */
    private function _uploadsOfNoted(string $name, string $model, string $foreignKey, array $noted, string $class, string $table): array
    {
        $row = $model !== '' && $foreignKey !== '' && (string) $noted[0] !== '' ? $this->_rowModel($model) : null;
        if ($row === null) {
            return $noted;
        }
        $this->_findRowsParent();
        $record = RowOwner::keyed($class, $table, $noted[0], $row);
        $parent = $this->_rowsParent($name, $row, $foreignKey, true, $record)[0];
        if ($parent !== null && $parent::class === $record::class && (string) $parent->getKey() === (string) $noted[0]) {
            return $noted;
        }
        $this->_noteUploadsParent($name, $this->_uploadsAt(), $parent);

        return $parent === null ? [null, ''] : [$parent->getKey(), self::_recordPrint(self::_recordHome($parent), $parent->getKey())];
    }

    /** O registro que o formulário tem agora, para saber se a anotação `up` ainda vale. */
    private function _uploadsAt(): string
    {
        $uo = $this->_known[self::DECLARED]['uo'] ?? null;

        return $uo !== null ? "k$uo" : (string) (($this->_known[self::SAVED]['p'] ?? '') ?: ($this->_known[self::LOADED]['p'] ?? ''));
    }
}
