<?php

namespace Mad\Grid;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Mad\Http\MadResponse;

/**
 * MadGridRowSelect — quais linhas podem ser marcadas (`<mad-row-select>`,
 * fórum #683).
 *
 * A caixa de seleção da linha obedece às MESMAS condições das ações da linha
 * (`display-condition`, `when-*`, `disabled-*`, `deny-condition`): a regra vira
 * uma {@see GridAction} e quem responde é ela. `otherwise` diz o que acontece
 * com a linha que não pode: `hide` (a caixa some, padrão) ou `disable` (a caixa
 * fica apagada, com a dica).
 *
 * ┌─ Onde a regra vale ────────────────────────────────────────────────────┐
 * │  Desenho: tabela, linhas agrupadas, cartões e a linha redesenhada      │
 * │  depois do Salvar. "Marcar a página" e "Marcar todas do filtro" só     │
 * │  marcam o que pode.                                                    │
 * │  Ação em lote pronta (`preset`) ou de método (`method`): o servidor    │
 * │  confere de novo, com o registro como está AGORA — quem não atende sai │
 * │  da lista e a pessoa é avisada de quantos ficaram de fora. No lote     │
 * │  grande, cada parte confere a sua.                                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Condição que falha (método que não existe, erro, campo que a linha não tem):
 * a linha não pode ser marcada, a listagem continua de pé e o log diz o nome.
 *
 * Quem confere é a tela, chamando a mesma condição antes de agir:
 *  - na tela aberta por uma ação em lote com `target`: ela recebe a lista como
 *    entrada da pessoa;
 *  - no botão comum que lê `selectedIds()` por conta própria sem ser
 *    `<mad-bulk-action>`.
 */
trait MadGridRowSelect
{
    /**
     * A regra, como o `<mad-row-select>` compilado a escreve (numa lista de um
     * item). Fica no estado cifrado porque a ação em lote roda sem o Blade; o
     * navegador não a escreve (ver _isModelAssignable). Vazia = toda linha pode
     * ser marcada, e a prop nem entra no estado. Listagem escrita à mão declara:
     *
     *     public array $gridSelectRule = ['when' => 'podeMarcar', 'otherwise' => 'disable'];
     */
    public array $gridSelectRule = [];

    /** Chaves da regra que são condição (as das ações da linha). */
    private const SELECT_RULE_CONDITIONS = ['when', 'whenField', 'disabled', 'deny'];

    /** Registros lidos por consulta ao conferir a regra. */
    private const SELECT_RULE_CHUNK = 500;

    /** Linhas do filtro que o "Marcar todas" confere, no máximo. */
    protected int $selectRuleScan = 20000;

    /** Marcados que a regra tirou desta ação (ainda sem aviso). */
    private int $_selRuleOut = 0;

    /** A seleção desta requisição já passou pela regra? */
    private bool $_selRuleScoped = false;

    /** A ação montada da regra (uma por requisição). */
    private ?GridAction $_selRuleAction = null;

    /** Regra do config compilado → estado. */
    protected function _applyRowSelectConfig(array $config): void
    {
        if (is_array($config['rowSelect'] ?? null) && $config['rowSelect'] !== []) {
            $this->gridSelectRule = [$config['rowSelect']];
            $this->_selRuleAction = null;
        }
    }

    /** A regra com ao menos uma condição, ou null. */
    private function _selRuleConfig(): ?array
    {
        if ($this->gridSelectRule === []) {
            return null;
        }
        $rule = array_is_list($this->gridSelectRule) ? $this->gridSelectRule[0] : $this->gridSelectRule;
        if (is_array($rule)) {
            foreach (self::SELECT_RULE_CONDITIONS as $key) {
                if (!empty($rule[$key])) {
                    return $rule;
                }
            }
        }
        static::_warnOnce('select-rule-empty', 'regra de seleção sem condição — ignorada.');

        return null;
    }

    private function _selRuleOn(): bool
    {
        return $this->selectable && $this->_selRuleConfig() !== null;
    }

    // ── A linha pode ser marcada? ────────────────────────────────────────

    /**
     * @param  array<string, mixed> $row a linha como o render a entrega às condições
     * @return array{ok: bool, mode: 'hide'|'disable', reason: string}
     */
    private function _selRuleVerdict(array $row): array
    {
        $rule = $this->_selRuleConfig() ?? [];
        $no   = ['ok' => false, 'mode' => ($rule['otherwise'] ?? '') === 'disable' ? 'disable' : 'hide', 'reason' => ''];
        $step = '';
        try {
            $act = $this->_selRuleAction ??= static::_actFromConfig(
                ['method' => 'rowSelect'] + array_intersect_key($rule, array_flip(self::SELECT_RULE_CONDITIONS))
            )?->resolveIn(...$this->_actionHosts());
            if ($act === null) {
                return $no;
            }
            // Nas ações da linha a condição que não dá para chamar é ignorada;
            // aqui ela nega: sem saber, a linha não entra no lote.
            foreach (['when' => $act->whenFn, 'whenField' => $act->whenFieldFn, 'disabled' => $act->disabledFn, 'deny' => $act->denyFn] as $key => $fn) {
                if ($fn === null) {
                    continue;
                }
                $cond = $rule[$key] ?? null;
                $step = is_array($cond) ? (string) ($cond['field'] ?? '') : (is_string($cond) ? $cond : $key);
                if (!is_callable($fn)) {
                    $this->_selRuleFailed($step, 'não existe ou não é public static');

                    return $no;
                }
                if (is_array($cond) && !static::_selRuleHasField($step, $row)) {
                    $this->_selRuleFailed($step, 'a linha não tem este campo');

                    return $no;
                }
            }
            $step = is_string($rule['when'] ?? null) ? $rule['when'] : $step;
            if (!$act->isVisible($row)) {
                return $no;
            }
            $step   = is_string($rule['deny'] ?? null) ? $rule['deny'] : $step;
            $reason = $act->denyReason($row);
            if ($reason !== '' || $act->isDisabled($row)) {
                return ['ok' => false, 'mode' => 'disable', 'reason' => $reason];
            }

            return ['ok' => true, 'mode' => $no['mode'], 'reason' => ''];
        } catch (\Throwable $e) {
            $this->_selRuleFailed($step, get_class($e));

            return $no;
        }
    }

    /** Só o nome da condição e o tipo da falha vão ao log: nada da linha. */
    private function _selRuleFailed(string $name, string $why): void
    {
        static::_warnOnce(
            'select-rule:' . $name . '|' . $why,
            'condição "' . static::_logSafe($name) . '" do <mad-row-select> falhou (' . $why . '): a linha não pode ser marcada.'
        );
    }

    /** O campo da condição existe onde ela o lê (o registro ou a linha)? */
    private static function _selRuleHasField(string $field, array $row): bool
    {
        $record = $row['__record'] ?? null;
        if ($record instanceof Model) {
            return array_key_exists($field, $record->getAttributes())
                || $record->hasGetMutator($field)
                || $record->hasAttributeGetMutator($field)
                || isset($record->{$field});
        }
        if ($record instanceof \ArrayAccess) {
            return isset($record->{$field}) || property_exists($record, $field);
        }

        return array_key_exists($field, $row);
    }

    // ── Os marcados, com o registro de agora ─────────────────────────────

    /**
     * Separa os ids: os que podem, os que a regra nega e os que não deu para
     * ler (a consulta da listagem não os devolve).
     *
     * @param  array<int|string, string> $ids
     * @return array{0: array<int|string, string>, 1: list<string>, 2: array<int|string, string>}
     */
    private function _selRuleSplit(array $ids): array
    {
        $ok = $no = $gone = [];
        foreach (array_chunk($ids, self::SELECT_RULE_CHUNK, true) as $chunk) {
            try {
                $rows = $this->_selRuleRows(array_values(array_map('strval', $chunk)));
            } catch (\Throwable $e) {
                Log::warning('MadDataGrid: ' . static::class . ' — a regra de seleção não conseguiu ler os registros (' . get_class($e) . ').');
                $rows = [];
            }
            foreach ($chunk as $key => $id) {
                $row = $rows[(string) $id] ?? null;
                if ($row === null) {
                    $gone[$key] = $id;
                } elseif ($this->_selRuleVerdict($row)['ok']) {
                    $ok[$key] = $id;
                } else {
                    $no[] = (string) $id;
                }
            }
        }

        return [$ok, $no, $gone];
    }

    /**
     * As linhas destes ids como a listagem as mostra, em lote. Fonte própria
     * (`sourceQuery()`): a linha dela, com as colunas extras. Tela com
     * `query()` próprio: a linha da página e, fora dela, o Model.
     *
     * @param  list<string> $ids
     * @return array<string, array<string, mixed>>
     */
    private function _selRuleRows(array $ids): array
    {
        $rows     = [];
        $model    = $this->_recordModel();
        $eloquent = $model !== '' && is_subclass_of($model, Model::class);
        $ownQuery = (new \ReflectionMethod($this, 'query'))->getDeclaringClass()->getName() !== MadDataGrid::class;

        if ($ownQuery || !$eloquent) {
            $this->_loadIfDeferred();
            $want = array_flip($ids);
            foreach ($this->_selRulePageRows() as $id => $row) {
                if (isset($want[$id])) {
                    $rows[(string) $id] = $row;
                }
            }
            $rest = array_values(array_filter($ids, static fn (string $id): bool => !isset($rows[$id])));
            if ($eloquent && $rest !== []) {
                $rows += $this->_selRuleModelRows($model::query()->whereKey($rest)->get()->all());
            }

            return $rows;
        }

        if ($this->_usesSource()) {
            $pk   = (new $model())->getKeyName();
            $read = function () use (&$rows, $ids, $pk): void {
                $rest = array_values(array_filter($ids, static fn (string $id): bool => !isset($rows[$id])));
                if ($rest === []) {
                    return;
                }
                $q = $this->_buildQuery();
                $q->whereIn('mad_src.' . $pk, $rest);
                if ($this->searchQuery) {
                    ($this->searchQuery)($q);
                }
                foreach ($q->get() as $row) {
                    $row = (object) (array) $row;
                    $rows[(string) ($row->{$pk} ?? '')] = $this->_actionRowData($row);
                }
            };
            // Coluna calculada pode depender do filtro (saldo do período):
            // primeiro com ele, depois sem, para o marcado que saiu do filtro.
            $read();
            $this->_withoutUserFilters($read);

            return $rows;
        }

        return $this->_selRuleModelRows($this->_bulkRecords($ids));
    }

    /**
     * Registros lidos juntos → linhas. A condição que lê uma relação
     * (`$row->cliente->ativo`) a carrega para o bloco inteiro de uma vez, em
     * vez de uma consulta por registro.
     *
     * @param  array<int|string, Model> $records
     * @return array<string, array<string, mixed>>
     */
    private function _selRuleModelRows(array $records): array
    {
        $records = new \Illuminate\Database\Eloquent\Collection(array_values($records));
        if (method_exists($records, 'withRelationshipAutoloading')) {
            $records->withRelationshipAutoloading();
        }
        $rows = [];
        foreach ($records as $record) {
            $rows[(string) $record->getKey()] = $this->_actionRowData($record);
        }

        return $rows;
    }

    /** @return array<int|string, array<string, mixed>> as linhas da página, pelo id do checkbox */
    private function _selRulePageRows(): array
    {
        $key  = $this->rowIdField();
        $rows = [];
        foreach ($this->_rows as $i => $row) {
            if (is_array($row)) {
                $rows[(string) ($row[$key] ?? $row['id'] ?? $i)] = $row;
            }
        }

        return $rows;
    }

    // ── Desenho ──────────────────────────────────────────────────────────

    /**
     * O que a caixa de cada linha da página mostra. A linha que não pode sai
     * da seleção: ela foi marcada antes de mudar, ou por outro caminho.
     *
     * @return array<int|string, array{ok: bool, mode: string, reason: string}>|null null = sem regra
     */
    private function _selRuleMarks(): ?array
    {
        if (!$this->_selRuleOn()) {
            return null;
        }
        $marks = array_map(fn (array $row): array => $this->_selRuleVerdict($row), $this->_selRulePageRows());

        // A tela não vai ser redesenhada (parte do lote grande, ação que não
        // muda a grade): a seleção fica como o navegador a tem.
        if ($this->selection !== [] && !$this->_skipFullRender && !$this->_quietAction) {
            $keep = array_values(array_filter($this->selection, static fn ($id): bool => $marks[(string) $id]['ok'] ?? true));
            if (count($keep) !== count($this->selection)) {
                $this->selection = $keep;
                MadGridSelection::put($this->_selectionKey(), $keep);
            }
        }

        return $marks;
    }

    /** A caixa de UMA linha redesenhada (manageRow); null = sem regra. */
    private function _selRuleRowMark(array $config, array $row): ?array
    {
        $this->_applyRowSelectConfig($config);

        return $this->_selRuleConfig() !== null ? $this->_selRuleVerdict($row) : null;
    }

    // ── Ação em lote ─────────────────────────────────────────────────────

    /**
     * A ação em lote chamada só recebe quem pode ser marcado AGORA. Com regra,
     * substitui o fim do {@see _bulkScopeCall()}: `$kept` são os marcados que a
     * listagem ainda mostra; daqui saem os argumentos da chamada, quantos
     * saíram da listagem e, quando não sobra ninguém (ou o mínimo da ação), a
     * resposta que a substitui.
     *
     * @return array{0: array, 1: int, 2: ?MadResponse}
     */
    private function _selRuleScope(string $method, array $data, array $cfg): array
    {
        $native = in_array($method, ['onBulkOpen', 'onBulkRun'], true);
        $preset = ($cfg['preset'] ?? '') !== '';
        $slot   = $native ? null : $this->_selRuleSlot($method, $data);
        // Argumentos por nome sem o do método: vale o `id`, como na chamada comum.
        $raw    = $slot !== null ? ($data[$slot] ?? (is_string($slot) ? ($data['id'] ?? null) : null)) : null;
        $sel    = $this->selectedIds();
        // O mesmo método também é ação da linha: o id solto tem a condição dela,
        // e a seleção que o método lê segue a conferência da ação em lote.
        if (is_scalar($raw) && (string) $raw !== '' && $this->_rowActionsCalling($method) !== []) {
            $kept = $this->_bulkInView($sel);
            if (count($kept) !== count($sel)) {
                $this->_logBulkDropped($method, count($sel) - count($kept));
            }
            $mine = array_intersect_key($sel, $this->_selRuleSplit($kept)[0]);
            if (count($mine) !== count($sel)) {
                $this->setSelectedIds($mine);
            }

            return [$data, 0, null];
        }

        $posted = MadGridSelection::normalize($raw);
        $all    = $sel + $posted;
        $kept   = $this->_bulkInView($all);
        if ($preset) {
            $kept += array_diff_key($all, $this->_keepsSelection() ? $kept : $this->_bulkInView($all, false));
        }
        if (count($kept) !== count($all)) {
            $this->_logBulkDropped($method, count($all) - count($kept));
        }
        [$ok, , $unread] = $this->_selRuleSplit($kept);
        if ($preset) {
            // Id que a listagem não alcança: a ação pronta o devolve como "não encontrado".
            $ok += $unread;
        }

        $this->_selRuleScoped = true;
        $mine = array_intersect_key($sel, $ok);
        if (count($mine) !== count($sel)) {
            $this->setSelectedIds($mine);
        }
        $base = $posted !== [] ? $posted : $sel;
        $left = array_intersect_key($base, $ok);
        $gone = count(array_diff_key($base, $kept));
        $out  = count($base) - $gone - count($left);

        if ($slot !== null) {
            $data = is_int($slot)
                ? $this->_selRuleArgs($data, $raw, $posted !== [] ? $left : [])
                : $this->_selRuleNamedArgs($method, $data, $slot, $raw !== null ? array_intersect_key($posted, $ok) : $mine);
        }

        $min = (int) ($cfg['min'] ?? 1);
        if ($preset || $out > 0) {
            $min = max(1, $min);
        }
        if ($gone + $out > 0 && count($left) < $min) {
            $resp = new MadResponse();
            if ($out === 0) {
                return [$data, $gone, $resp->toast(__('grid.bulk_dropped_all'), 'warning')];
            }
            if ($left === []) {
                return [$data, $gone, $resp->toast(mad_t('mad.grid.select_rule_none'), 'warning')];
            }

            return [$data, $gone, $this->_selRuleToast($resp, $out)
                ->toast(trans_choice('grid.bulk_min', $min, ['count' => $min]), 'warning')];
        }
        $this->_selRuleOut += $out;

        return [$data, $gone, null];
    }

    /**
     * Onde a chamada traz os ids: a posição 0 ou, em argumentos por nome, o 1º
     * parâmetro do método. null = o método não recebe a seleção.
     */
    private function _selRuleSlot(string $method, array $data): int|string|null
    {
        if ($data === []) {
            return null;
        }
        if (array_is_list($data)) {
            return 0;
        }
        $param = method_exists($this, $method) ? ((new \ReflectionMethod($this, $method))->getParameters()[0] ?? null) : null;

        return $param?->getName();
    }

    /** Argumentos em ordem: a lista só com os ids que podem, no formato em que ela veio. */
    private function _selRuleArgs(array $data, mixed $raw, array $left): array
    {
        if (is_array($raw)) {
            $data[0] = array_is_list($raw) ? array_values($left) : $left;
        } elseif (is_scalar($raw) && (string) $raw !== '') {
            $data[0] = is_int($raw) ? (int) reset($left) : implode(',', $left);
        }

        return $data;
    }

    /** Argumentos por nome: o método em lote recebe a lista dele, nunca o pedido inteiro. */
    private function _selRuleNamedArgs(string $method, array $data, string $slot, array $ids): array
    {
        $params = (new \ReflectionMethod($this, $method))->getParameters();
        $type   = $params[0]->getType();
        $name   = $type instanceof \ReflectionNamedType ? $type->getName() : '';
        if ($name === 'array' && count($params) === 1) {
            return [$ids];
        }
        if ($name === \Mad\Http\MadRequest::class) {
            return ['ids' => $ids];
        }
        if (in_array($name, ['int', 'float', 'string'], true)) {
            if (array_key_exists($slot, $data) || array_key_exists('id', $data)) {
                $data[$slot] = $name === 'string' ? implode(',', $ids) : (string) reset($ids);
            }

            return $data;
        }
        $data[$slot] = $ids;

        return $data;
    }

    /**
     * A seleção de uma ação em lote que não passou pelo {@see _selRuleScope()}
     * (o método da tela chamou `onBulkRun()`/`onBulkOpen()` por conta própria).
     *
     * @return array<int|string, string>
     */
    private function _selRuleSelected(): array
    {
        $ids = $this->selectedIds();
        if ($ids === [] || $this->_selRuleScoped || !$this->_selRuleOn()) {
            return $ids;
        }
        $this->_selRuleScoped = true;
        [$ok, $no, $unread] = $this->_selRuleSplit($ids);
        if ($no !== []) {
            $this->_selRuleOut += count($no);
            $ids = array_intersect_key($ids, $ok + $unread);
            $this->setSelectedIds($ids);
        }

        return $ids;
    }

    /**
     * Ação pronta: a regra de novo com os registros já lidos para ela — é o que
     * cobre cada parte do lote grande. Devolve só os ids que seguem; os que ela
     * nega são somados ao aviso e não ficam marcados.
     *
     * @param  list<string>         $ids
     * @param  array<string, Model> $records
     * @return list<string>
     */
    private function _selRuleRecords(array $ids, array $records): array
    {
        if ($ids === [] || !$this->_selRuleOn()) {
            return $ids;
        }
        $plain = !$this->_usesSource()
            && (new \ReflectionMethod($this, 'query'))->getDeclaringClass()->getName() === MadDataGrid::class;
        if ($plain) {
            $keep = array_values(array_filter($ids, fn (string $id): bool => !isset($records[$id])
                // Uma cópia: o decorateRow() da tela pode mexer no registro que vai ser gravado.
                || $this->_selRuleVerdict($this->_actionRowData(clone $records[$id]))['ok']));
        } else {
            [$ok]  = $this->_selRuleSplit($ids);
            $allow = array_flip(array_map('strval', $ok));
            $keep  = array_values(array_filter($ids, static fn (string $id): bool => isset($allow[$id]) || !isset($records[$id])));
        }
        $this->_selRuleOut += count($ids) - count($keep);

        return $keep;
    }

    /** Lote grande: a conta das partes anda no próprio lote, para um aviso só no fim. */
    private function _selRuleIntoJob(array $job): array
    {
        if ($this->_selRuleOut > 0) {
            $job['ruled'] = (int) ($job['ruled'] ?? 0) + $this->_selRuleOut;
            $this->_selRuleOut = 0;
        }

        return $job;
    }

    /** Aviso de quantos marcados ficaram de fora. */
    private function _selRuleToast(MadResponse $resp, int $out): MadResponse
    {
        return $resp->toast(
            $out === 1 ? mad_t('mad.grid.select_rule_out_one') : mad_t('mad.grid.select_rule_out_many', ['count' => static::_bulkNumber($out)]),
            'warning'
        );
    }

    /** Depois da ação: o aviso, junto da resposta dela. */
    private function _selRuleNotice(mixed $result): mixed
    {
        $out = $this->_selRuleOut;
        $this->_selRuleOut = 0;
        if (!$this->_skipFullRender) {
            $this->forceFullRender();
        }
        if ($result !== null && !is_scalar($result) && !$result instanceof MadResponse) {
            return $result;
        }

        return $this->_selRuleToast($result instanceof MadResponse ? $result : new MadResponse(), $out);
    }

    // ── Marcar todas do filtro ───────────────────────────────────────────

    /**
     * "Marcar todas do filtro que podem ser marcadas": confere as linhas do
     * filtro na ordem da tela, em blocos, até o teto da seleção
     * ({@see MadGridSelection::MAX}) ou das linhas conferidas
     * ({@see $selectRuleScan}). Parou num deles: o aviso diz.
     */
    private function _selRuleSelectAll(): MadResponse
    {
        $resp = new MadResponse();
        $scan = max(1, $this->selectRuleScan);
        $ids  = $this->_filteredIds($scan + 1);
        $more = count($ids) > $scan;
        $ok   = [];
        foreach (array_chunk(array_slice($ids, 0, $scan), self::SELECT_RULE_CHUNK) as $chunk) {
            array_push($ok, ...array_values($this->_selRuleSplit($chunk)[0]));
            if (count($ok) > MadGridSelection::MAX) {
                break;
            }
        }
        $capped = count($ok) > MadGridSelection::MAX;
        $ok     = array_slice($ok, 0, MadGridSelection::MAX);
        $this->setSelectedIds($ok);
        $this->_selectAllPut([
            'sig'    => $this->_userFilterSignature(),
            'hash'   => static::_idsHash($ok),
            'n'      => count($ok),
            'capped' => $capped || $more,
        ]);
        $this->loadData();
        $this->forceFullRender();

        $count = static::_bulkNumber(count($ok));
        if ($capped) {
            return $resp->toast(mad_t('mad.grid.select_rule_max', ['count' => $count]), 'warning');
        }
        if ($more) {
            return $resp->toast(mad_t('mad.grid.select_rule_scan', ['scan' => static::_bulkNumber($scan), 'count' => $count]), 'warning');
        }

        return $ok === [] ? $resp->toast(mad_t('mad.grid.select_rule_empty'), 'info') : $resp;
    }
}
