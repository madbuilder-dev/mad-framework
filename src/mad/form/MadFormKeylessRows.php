<?php

namespace Mad\Form;

use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Mad\Database\QuerySource;
use Mad\Support\MadCache;

/**
 * Detail Form e Lista de itens sobre uma tabela SEM coluna de chave (tabela
 * legada importada). As linhas não têm identidade, e gravar é trocar o conjunto:
 * tirar as que a tela tinha e incluir as que vieram.
 *
 * O que a tela tinha é reconhecido pelo CONTEÚDO da linha no banco. No estado
 * cifrado, na entrada da lista em `$_known`, `r` = a impressão digital de cada
 * linha que a tela mostrou ou gravou. O Salvar só tira linha que está ali, e o
 * que ele não reconhece fica: a leitura que falhou, o item de outra pessoa. Se
 * falta uma linha que a tela mostrou, outra pessoa mudou os itens: a lista não é
 * gravada, e a pessoa recebe o aviso para recarregar.
 *
 * Cinco limites conhecidos:
 *  - o que outra pessoa grava entre a gravação da lista e o fim do MESMO pedido
 *    passa a contar como da tela, e pode sair no Salvar seguinte. Sem chave, não
 *    há como separar isso do que o código da tela gravou depois do `save()`;
 *  - em banco que não seja PostgreSQL, SQLite, MySQL ou MariaDB não há como apagar
 *    uma linha só: a lista que mostra apenas parte das linhas não é gravada;
 *  - se outra pessoa tirou um item e um botão desta tela gravou na mesma tabela
 *    antes do Salvar, o item pode voltar sem aviso;
 *  - o código que relê do banco só parte das colunas e põe essas linhas na lista:
 *    elas contam como novas, e o item se repete;
 *  - a linha posta pelo código que é igual à de outra pessoa em tudo o que se vê
 *    (as colunas do `toArray()`) conta como ela. Coluna que o Model esconde pode
 *    perder o valor quando a linha é regravada.
 *
 * MariaDB com `innodb_snapshot_isolation` ligado: na gravação ao mesmo tempo o
 * banco recusa a trava, o Salvar inteiro é desfeito com erro e o que a outra
 * pessoa gravou fica.
 *
 * @internal parte do MadForm
 */
trait MadFormKeylessRows
{
    /** @var array<class-string, array{object, object}> a marca de cada tabela sem chave quando o estado chegou: ver _wroteHere() */
    private array $_keylessMarks = [];

    /** @var array<string, array<int, array<string,mixed>>> as linhas de cada lista como o navegador as mandou. Não serializado. */
    private array $_rowsFromBrowser = [];

    /**
     * As linhas da consulta na ordem da chave. O Model de uma tabela sem chave
     * pode não dizer isso (o Laravel supõe `id`), e o banco recusa a ordenação:
     * só então a leitura é refeita sem ela.
     *
     * @return list<object>
     */
    private function _readDetailRows(object $query, object $probe): array
    {
        $key = (string) $probe->getKeyName();
        try {
            return QuerySource::recordsFromQuery($query, $key);
        } catch (QueryException $e) {
            if ($key === '' || $this->_detailHasKeyColumn($probe)) {
                throw $e;
            }

            return QuerySource::recordsFromQuery($query);
        }
    }

    /** Anota o conteúdo das linhas sem chave que a tela está mostrando. @param iterable<object> $rows */
    private function _rememberKeyless(string $name, iterable $rows, string $fk): void
    {
        if (!isset($this->_known[$name])) {
            return;
        }
        $prints = [];
        foreach ($rows as $row) {
            if ($row instanceof Model) {
                $prints[] = self::_keylessPrint($row);
                $this->_known[$name]['rm'] = [get_class($row), $fk];
                $this->_keylessMarks[get_class($row)] = self::_keylessMark(get_class($row));
            }
        }
        $this->_known[$name]['r'] = $prints;
    }

    /** O estado chegou: daqui em diante, gravação numa dessas tabelas é deste pedido. */
    private function _markKeylessTables(): void
    {
        foreach ($this->_known as $name => $entry) {
            // Lista que abriu vazia ainda não diz o Model: vale o que a tela declarou.
            $cls = self::_mayBeKeyless($entry) ? $this->_keylessSource((string) $name, $entry)[0] : null;
            if (is_string($cls) && is_a($cls, Model::class, true)) {
                $this->_keylessMarks[$cls] ??= self::_keylessMark($cls);
            }
        }
    }

    /**
     * Dois objetos da memória do pedido: o 1º troca quando este pedido grava na
     * tabela do Model; os dois, quando uma transação é desfeita.
     *
     * @return array{object, object}
     */
    private static function _keylessMark(string $cls): array
    {
        $table = strtolower((string) preg_replace('/^.*\./', '', (new $cls())->getTable()));
        $new   = static fn (): object => new \stdClass();

        return [MadCache::once('form.keyless:' . $table, $new, [$table]), MadCache::once('form.keyless', $new)];
    }

    /**
     * O código desta tela já gravou na tabela neste pedido (limpou os itens antes
     * do `save()`)? Com uma transação desfeita no meio não se sabe: vale "não".
     */
    private function _wroteHere(string $cls): bool
    {
        [$table, $all]       = $this->_keylessMarks[$cls] ?? [null, null];
        [$tableNow, $allNow] = self::_keylessMark($cls);

        return $all === $allNow && $table !== $tableNow;
    }

    /**
     * Linhas postas pelo código da tela (`:rows`, `$form->fields[...]`) numa
     * tabela sem chave: são da tela as linhas do banco com os mesmos valores.
     *
     * @param array<int, mixed> $rows
     */
    private function _noteKeylessRows(string $name, string $cls, string $foreignKey, mixed $parentId, array $rows): void
    {
        try {
            if ($this->_detailHasKeyColumn(new $cls())) {
                return;
            }
            [$shown] = self::_storedAmong($cls, $foreignKey, $parentId, $rows);
        } catch (\Throwable) {
            return;   // sem leitura, a tela não tem linha nenhuma: nada é apagado
        }
        if ($shown !== []) {
            $this->_drawing($name);
            $this->_remember($name, $parentId, []);
            $this->_rememberKeyless($name, $shown, $foreignKey);
        }
    }

    // ── Linhas postas pelo código numa lista que a tela já tem ──────────────
    //
    // O código gera itens no banco e os mostra, ou relê a tabela (`setRows()`,
    // `$form->fields[...]`). São linhas que já estão gravadas: sem reconhecê-las,
    // o Salvar as incluiria de novo. Só conta a que traz todas as colunas do
    // toArray() com os valores do banco. Na dúvida a linha é nova: item repetido
    // se vê e se tira; item perdido, não.

    /** O desenho em curso mostra `$rows`. Se ele não chegar ao navegador, renderDiscarded() desfaz. */
    private function _keylessDrawn(string $name, array $rows): void
    {
        $entry  = $this->_known[$name] ?? null;
        $source = $this->_sourceRecord instanceof Model ? (string) $this->_sourceRecord->getKey() : null;
        if (!self::_mayBeKeyless($entry) || ($source !== null && $source !== (string) $entry['p'])) {
            return;
        }
        $noted = $this->_keylessWithCode($name, $entry, $rows, true);
        if ($noted !== $entry) {
            $this->_drawing($name);
            $this->_known[$name] = $noted;
        }
    }

    /** A resposta leva `$rows` ao navegador: a lista inteira, ou linhas a mais. */
    private function _keylessSent(string $name, array $rows, bool $replace): void
    {
        $now    = $this->_known[$name] ?? null;
        $before = $this->_beforeDraw[$name] ?? null;   // o que a tela tinha antes do desenho desta ação
        if (!self::_mayBeKeyless($now)) {
            return;
        }
        $same = self::_mayBeKeyless($before) && (string) $before['p'] === (string) $now['p'];
        if ($same && $replace) {
            // O desenho pode ter lido outras linhas: ao navegador vão estas.
            $this->_known[$name] = $before;
            $this->_settleKeylessRows($name);
            $now = $this->_known[$name];
        } elseif ($same) {
            $this->_beforeDraw[$name] = $this->_keylessWithCode($name, $before, $rows, false);
        }
        $this->_known[$name] = $this->_keylessWithCode($name, $now, $rows, $replace);
    }

    /** O que o formulário sabe da lista serve para uma tabela sem chave? */
    private static function _mayBeKeyless(mixed $entry): bool
    {
        return is_array($entry) && is_array($entry['r'] ?? null) && ($entry['k'] ?? null) === [];
    }

    /**
     * `$entry` com as linhas do banco que o código pôs na lista. Se `$rows` é a
     * lista inteira e o código a trocou toda por linhas do banco, o que a tela
     * tinha e não existe mais deixa de contar.
     *
     * @param  array<string,mixed> $entry
     * @return array<string,mixed>
     */
    private function _keylessWithCode(string $name, array $entry, array $rows, bool $whole): array
    {
        $byCode     = $this->_rowsByCode($name, $rows);
        [$cls, $fk] = $byCode !== [] ? $this->_keylessSource($name, $entry) : [null, ''];
        if ($cls === null) {
            return $entry;
        }
        try {
            if ($this->_detailHasKeyColumn(new $cls())) {
                return $entry;
            }
            [$found, $now] = self::_storedAmong($cls, $fk, $entry['p'], $byCode, $entry['r'], true, $this->_wroteHere($cls));
        } catch (\Throwable) {
            return $entry;
        }
        if ($found === []) {
            return $entry;
        }
        $shown = $whole && count($found) === count($rows)
            ? self::_withoutPrints($entry['r'], self::_withoutPrints($entry['r'], $now))
            : $entry['r'];
        $found = array_values(array_map(self::_keylessPrint(...), $found));

        return ['r' => [...$shown, ...self::_withoutPrints($found, $shown)], 'rm' => [$cls, $fk]] + $entry;
    }

    /**
     * As linhas a gravar, menos as que já estão no banco e a tela não mostrou: o
     * código as leu e pôs na lista durante o Salvar. Elas ficam como estão.
     *
     * @param  list<string> $shown
     * @return array<int, array<string,mixed>> com os índices de `$rows`, que dizem a posição do item na lista
     */
    private function _withoutStoredByCode(string $name, string $cls, string $fk, mixed $parentId, array $rows, array $shown): array
    {
        $byCode = $this->_rowsByCode($name, $rows);
        if ($byCode === []) {
            return $rows;
        }
        try {
            [$found] = self::_storedAmong($cls, $fk, $parentId, $byCode, $shown, true);
        } catch (\Throwable) {
            return $rows;
        }
        $mine = array_count_values($shown);
        foreach ($found as $i => $stored) {
            $print = self::_keylessPrint($stored);
            if (($mine[$print] ?? 0) > 0) {
                $mine[$print]--;
            } else {
                unset($rows[$i]);
            }
        }

        return $rows;
    }

    /** As linhas de `$rows` que não são as que o navegador mandou, com os índices. */
    private function _rowsByCode(string $name, array $rows): array
    {
        $sent = array_filter(array_map(
            static fn (array $row): array => array_diff_key($row, ['__id' => 1]),
            $this->_rowsFromBrowser[$name] ?? [],
        ));

        return array_filter($rows, static function (mixed $row) use (&$sent): bool {
            foreach (is_array($row) ? $sent : [] as $i => $values) {
                if (self::_sameValues($values, $row)) {
                    unset($sent[$i]);

                    return false;
                }
            }

            return is_array($row);
        });
    }

    /** @return array{class-string|null, string} o Model e a coluna de ligação da lista */
    private function _keylessSource(string $name, array $entry): array
    {
        if (is_array($entry['rm'] ?? null)) {
            return $entry['rm'];
        }
        $declared = (array) ($this->_known[self::DECLARED]['d'][$name] ?? []);
        $model    = $this->_rowModel((string) ($declared['m'] ?? ''));
        $fk       = (string) ($declared['f'] ?? '');

        return $model !== null && $fk !== '' ? [$model::class, $fk] : [null, ''];
    }

    /**
     * Quais de `$rows` são linhas do banco deste pai, uma para uma, pelas colunas
     * em comum ou, com `$full`, só as que trazem todas as colunas do toArray().
     *
     * @param  list<string> $first impressões das linhas que casam primeiro (as que a tela já tinha)
     * @param  bool         $full  a linha com só parte das colunas não vale
     * @param  bool         $loose vale também a linha que não diz de que pai é
     * @return array{array<array-key, Model>, list<string>} índice em `$rows` => linha do banco, e as impressões de todas as do banco
     */
    private static function _storedAmong(string $cls, string $fk, mixed $parentId, array $rows, array $first = [], bool $full = false, bool $loose = false): array
    {
        $rows = array_filter($rows, static fn (mixed $row): bool => is_array($row)
            && (isset($row[$fk]) ? is_scalar($row[$fk]) && (string) $row[$fk] === (string) $parentId : $loose));
        if ($rows === []) {
            return [[], []];
        }
        $stored = $cls::query()->where($fk, '=', $parentId)->get()->all();
        $prints = array_map(self::_keylessPrint(...), $stored);
        $first  = array_flip($first);
        $order  = array_map(static fn (string $print): int => isset($first[$print]) ? 0 : 1, $prints);
        asort($order);
        $found = [];
        foreach (array_keys($order) as $at) {
            $seen = $stored[$at]->toArray();
            $raw  = $stored[$at]->getRawOriginal();
            foreach ($full ? [array_intersect_key($seen, $raw), array_intersect_key($raw, $seen)] : [$seen, $raw] as $values) {
                foreach ($rows as $i => $row) {
                    // Com `$full`, a coluna que falta em `$row` reprova em _sameValues().
                    $common = $full ? (isset($row[$fk]) ? $values : array_diff_key($values, [$fk => 1])) : array_intersect_key($values, $row);
                    if (count($common) > (isset($row[$fk]) ? 1 : 0) && self::_sameValues($common, $row)) {
                        $found[$i] = $stored[$at];
                        unset($rows[$i]);
                        continue 3;
                    }
                }
            }
        }

        return [$found, $prints];
    }

    /** `$row` tem todos os `$values`, comparados como texto? */
    private static function _sameValues(array $values, array $row): bool
    {
        $text = static fn (mixed $value): ?string => match (true) {
            $value === null, is_resource($value) => null,
            is_scalar($value) => (string) (is_bool($value) ? (int) $value : $value),
            default => (string) json_encode($value),
        };
        foreach ($values as $column => $value) {
            if (!array_key_exists($column, $row) || $text($value) !== $text($row[$column])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Troca, numa transação só, as linhas que a tela tinha pelas que vieram.
     *
     * @param list<string>|null $shown o que a tela tinha; `null` = ela não diz (aberta antes desta versão)
     * @param bool              $drop  `false` = a tela não carregou as linhas deste pai: nada sai
     *
     * @throws KeylessRowsUnclear nada foi gravado
     */
    private function _replaceKeylessRows(string $name, string $cls, string $fk, mixed $parentId, ?array $shown, bool $drop, object $record, \Closure $insert): void
    {
        $kept = $added = [];
        (new $cls())->getConnection()->transaction(function () use ($cls, $fk, $parentId, $shown, $drop, $insert, &$kept, &$added): void {
            [$lock, $kept] = self::_withoutSql(function () use ($cls, $fk, $parentId, $shown, $drop): array {
                $lock = self::_lockKeylessRows($cls, $fk, $parentId);

                return [$lock, $drop
                    ? $this->_dropKeylessRows($cls, $fk, $parentId, $shown, $lock)
                    : self::_keylessPrints($cls, $fk, $parentId, $lock)];
            });
            $insert();
            $added = self::_withoutPrints(self::_withoutSql(static fn (): array => self::_keylessPrints($cls, $fk, $parentId, $lock)), $kept);
        });
        $this->_remember($name, $parentId, [], $record);
        if (isset($this->_known[$name])) {
            $this->_known[$name]['r'] = $added;
            $this->_known[$name]['rm'] = [$cls, $fk];
            // Fora do estado: ver _settleKeylessRows().
            $this->_known[$name]['s'] = $kept;
        }
    }

    /** Roda `$run`; o erro do banco sobe sem o SQL. */
    private static function _withoutSql(\Closure $run): array
    {
        try {
            return $run();
        } catch (\PDOException $e) {
            throw new KeylessRowsDbError($e);
        }
    }

    /**
     * O código da tela pode ter mudado as linhas depois de gravá-las (um total,
     * a situação), incluído outras (o frete) ou apagado: o que a tela "tem" é o
     * que ficou no banco no fim do pedido, menos o que ela não tinha mostrado.
     * Vale também para a ação que apaga itens sem salvar. Chamado ao montar o
     * estado; `$only` = só esta lista.
     */
    private function _settleKeylessRows(?string $only = null): void
    {
        foreach ($only === null ? $this->_known : [$only => $this->_known[$only] ?? null] as $name => $entry) {
            if (!is_array($entry) || !is_array($entry['rm'] ?? null) || !is_array($entry['r'] ?? null)) {
                continue;
            }
            [$cls, $fk] = $entry['rm'];
            $kept = $entry['s'] ?? null;   // null = este pedido não gravou a lista
            unset($this->_known[$name]['s']);
            try {
                if ($kept === null && !$this->_wroteHere($cls)) {
                    continue;
                }
                $now = self::_keylessPrints($cls, $fk, $entry['p']);
            } catch (\Throwable) {
                continue;
            }
            if ($kept !== null && self::_withoutPrints($kept, $now) === []) {
                $this->_known[$name]['r'] = self::_withoutPrints($now, $kept);
            } elseif (self::_withoutPrints($now, [...$entry['r'], ...($kept ?? [])]) === []) {
                // Só saíram linhas: as da tela são as que sobraram.
                $this->_known[$name]['r'] = self::_withoutPrints($entry['r'], self::_withoutPrints($entry['r'], $now));
            }
            // Senão o código mexeu também no que a tela não mostrou: não dá para
            // separar, e o que ela tinha fica como estava.
        }
    }

    /**
     * Tranca as linhas do pai antes de conferir: a gravação de outra pessoa ao
     * mesmo tempo espera por esta, ou já aparece aqui. O que se lê aqui não serve:
     * no PostgreSQL, a leitura que esperou pela trava não vê as linhas incluídas
     * nesse meio-tempo. A seguinte também vai com trava porque, no MySQL, a leitura
     * comum repete a foto do começo da transação.
     *
     * @return bool `false` = o banco não tranca aqui (usuário sem direito de alterar
     *              a tabela, view agrupada): as leituras seguem sem trava. A
     *              disputa com outra gravação e a espera cortada pelo tempo
     *              máximo do comando sobem
     */
    private static function _lockKeylessRows(string $cls, string $fk, mixed $parentId): bool
    {
        try {
            (new $cls())->getConnection()->transaction(static fn () => $cls::query()->where($fk, '=', $parentId)->lockForUpdate()->get());

            return true;
        } catch (QueryException $e) {
            if (self::_waitWasCut($e) || (new ConcurrencyErrorDetector())->causedByConcurrencyError($e)) {
                throw $e;
            }

            return false;
        }
    }

    /**
     * O banco desistiu de esperar a trava: há outra gravação em curso, e ler sem
     * trava daria a foto de antes dela. O detector do Laravel não conhece estes.
     */
    private static function _waitWasCut(QueryException $e): bool
    {
        // PostgreSQL: lock_timeout (55P03) e statement_timeout (57014). MariaDB:
        // max_statement_time (70100, erro 1969). MySQL: comando interrompido (70100,
        // erro 1317) e max_execution_time (3024, que vem com o HY000 genérico).
        return in_array((string) $e->getCode(), ['55P03', '57014', '70100'], true) || (int) ($e->errorInfo[1] ?? 0) === 3024;
    }

    /**
     * Tira do banco as linhas que a tela tinha.
     *
     * @param  list<string>|null $shown
     * @return list<string> impressões das linhas que ficaram
     *
     * @throws KeylessRowsUnclear
     */
    private function _dropKeylessRows(string $cls, string $fk, mixed $parentId, ?array $shown, bool $lock): array
    {
        $stored = self::_keylessPrints($cls, $fk, $parentId, $lock);
        if ($stored === [] && !$shown) {
            return [];
        }
        $kept = self::_withoutPrints($stored, $shown ?? []);
        $mine = self::_withoutPrints($stored, $kept);
        // Falta uma linha que a tela mostrou: outra pessoa a mudou ou tirou. A não
        // ser que o código desta tela tenha apagado antes de salvar.
        if ($shown === null || (count($mine) < count($shown) && ($kept !== [] || !$this->_wroteHere($cls)))) {
            throw new KeylessRowsUnclear();
        }
        if ($mine === []) {
            return $kept;
        }
        if ($kept === []) {
            $gone = $cls::query()->where($fk, '=', $parentId)->delete();
        } else {
            try {
                $gone = self::_deleteKeylessPrints($cls, $fk, $parentId, array_count_values($mine), $lock);
            } catch (QueryException $e) {   // view, coluna que o banco não compara
                if (in_array((string) $e->getCode(), ['40001', '40P01'], true)) {
                    throw $e;   // impasse: o banco já desfez o Salvar inteiro
                }
                throw new KeylessRowsUnclear();   // sem `$e`: o SQL dele traz as colunas da linha
            }
        }
        // Saiu mais ou menos do que se leu: outra gravação entrou no meio.
        if ($gone !== count($mine)) {
            throw new KeylessRowsUnclear();
        }

        return $kept;
    }

    /**
     * Apaga só as linhas com estas impressões, uma a uma: pelo endereço físico
     * (PostgreSQL e SQLite) ou pelos valores de todas as colunas (MySQL e
     * MariaDB). Outro banco: nenhuma sai.
     *
     * @param  array<array-key,int> $prints impressão => quantas linhas
     * @return int quantas saíram
     */
    private static function _deleteKeylessPrints(string $cls, string $fk, mixed $parentId, array $prints, bool $lock): int
    {
        $query   = static fn () => $cls::query()->where($fk, '=', $parentId);
        $base    = $query()->getQuery();
        $table   = $query()->getModel()->getTable();
        $grammar = $base->getGrammar();
        $place   = match ($base->getConnection()->getDriverName()) {
            'pgsql'            => $grammar->wrapTable($table) . '.ctid::text',
            'sqlite'           => $grammar->wrapTable($table) . '.rowid',
            'mysql', 'mariadb' => '',
            default            => null,
        };
        if ($place === null) {
            return 0;
        }

        $rows = $place === ''
            ? $query()->lock($lock ?: null)->get()
            : $query()->select($table . '.*')->selectRaw($place . ' as __mad_place')->lock($lock ?: null)->get();
        $gone = 0;
        $at   = [];
        foreach ($rows as $row) {
            $print = self::_keylessPrint($row);
            $many  = $prints[$print] ?? 0;
            if ($many < 1) {
                continue;
            }
            if ($place !== '') {
                $prints[$print]--;
                $at[] = $row->getRawOriginal('__mad_place');
                continue;
            }
            $prints[$print] = 0;
            $same = $query();
            foreach ($row->getRawOriginal() as $column => $value) {
                $name = $table . '.' . $column;
                if ($value === null) {
                    $same->whereNull($name);
                    continue;
                }
                if (is_int($value)) {   // BIT não passa por texto
                    $same->where($name, '=', $value);
                    continue;
                }
                // Como texto e em bytes: "a" não é "A", e o decimal compara com
                // o que foi lido. Conteúdo binário não passa por texto.
                $text = mb_check_encoding((string) $value, 'UTF-8') ? 'cast(' . $grammar->wrap($name) . ' as char)' : $grammar->wrap($name);
                $same->whereRaw('cast(' . $text . ' as binary) = cast(? as binary)', [(string) $value]);
            }
            $gone += $same->limit($many)->delete();
        }
        foreach (array_chunk($at, 500) as $chunk) {
            $gone += $query()->whereIn($base->getConnection()->raw($place), $chunk)->delete();
        }

        return $gone;
    }

    /** @return list<string> impressões das linhas do pai, como estão no banco */
    private static function _keylessPrints(string $cls, string $fk, mixed $parentId, bool $lock = false): array
    {
        return array_values($cls::query()->where($fk, '=', $parentId)->lock($lock ?: null)->get()
            ->map(static fn (Model $row): string => self::_keylessPrint($row))->all());
    }

    /**
     * Impressão digital do conteúdo de uma linha, como ela está no banco. Entram
     * todas as colunas, e a impressão vai no estado da tela: com a chave do app,
     * quem a visse não teria como testar palpites do valor.
     */
    private static function _keylessPrint(Model $row): string
    {
        $values = $row->getRawOriginal();
        unset($values['__mad_place']);
        ksort($values);
        foreach ($values as $column => $value) {
            if (is_resource($value)) {   // bytea do PostgreSQL
                $values[$column] = (string) stream_get_contents($value, -1, 0);
                rewind($value);
            } elseif ($value !== null) {
                $values[$column] = (string) $value;
            }
        }

        // O prefixo impede que o PHP trate uma impressão só de dígitos como número.
        return 'r' . substr(hash_hmac('sha256', serialize([$row->getTable(), $values]), 'mad-keyless-row|' . MadFormRegistry::getSecret()), 0, 20);
    }

    /**
     * `$prints` menos `$less`, contando as repetidas.
     *
     * @param  list<string> $prints
     * @param  list<string> $less
     * @return list<string>
     */
    private static function _withoutPrints(array $prints, array $less): array
    {
        $left = array_count_values($less);

        return array_values(array_filter($prints, static function (string $print) use (&$left): bool {
            if (($left[$print] ?? 0) < 1) {
                return true;
            }
            $left[$print]--;

            return false;
        }));
    }
}
