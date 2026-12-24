<?php

namespace Mad\Form;

use Illuminate\Database\Eloquent\Model;
use Mad\Database\RowOwner;
use Mad\Http\MadStateCrypt;
use Mad\Service\MadDbFile;

/**
 * De qual registro são os anexos que a página mostra num Upload Múltiplo.
 *
 * O Salvar só tira um anexo com prova: a página mostrou aquele anexo, daquele
 * registro, e ele não voltou. A prova é o valor cifrado que o campo põe ao lado
 * da lista (`__mad_upload_list[campo]`), no mesmo HTML que a desenha. Sem ele
 * (botão com ação própria num formulário com envio, formulário em leitura,
 * página aberta por uma versão sem ele) ou com ele recusado, não sai nada.
 *
 * O valor leva: o formulário e o campo (`f`, `n`), onde o campo grava (`b`), de
 * quem é a página (`u`), o registro (`r`), os anexos mostrados (`k`) e um número
 * sorteado (`i`). Caminhos e chaves vão como impressão, nunca o texto: servem
 * só para comparar. O que sai é sempre a linha lida no banco.
 *
 * O estado da tela guarda uma anotação por campo, em `$_known[DECLARED]['ul']`:
 *
 *   - `i`, `r`: o número e o registro da lista que foi ENTREGUE. É o que diz de
 *     quem é a página quando o valor não vem;
 *   - `k`, `g`: depois de um Salvar, a lista como a página ficou, e os caminhos
 *     que ela mostra e que não são (mais) deste registro. Valem no lugar do `k`
 *     do valor enquanto o número for o mesmo;
 *   - `w`: arquivos que esta página gravou sem que a resposta pudesse dizer a
 *     ela qual é qual: registro e, por caminho, a impressão de cada um. O campo
 *     os manda de novo a cada Salvar, e eles não se repetem;
 *   - `c`: a página foi desenhada para outro registro ("Salvar como novo"): os
 *     anexos que o valor lista não são deste;
 *   - `v`: o código da tela trocou o valor do campo por `fill([...])` depois do
 *     desenho: ele não é mais do registro que o formulário abriu ou gravou.
 *
 * `$_known[DECLARED]['uo']` é a chave do objeto que não é Model com que o código
 * da tela preencheu o formulário depois do desenho: o próximo desenho lê dela os
 * anexos gravados em outra tabela.
 *
 * O botão de anexo não mostra lista, e o arquivo escolhido fica nele depois do
 * Salvar. O que ele gravou fica anotado em `$_known[DECLARED]['at']` (registro
 * => impressões dos arquivos), e o mesmo arquivo não vai para outro registro.
 *
 * Um registro é `<tabela>:<chave>`, em impressões (_recordPrint). '' = cadastro
 * novo; null = não se sabe.
 *
 * O formulário preenchido com uma lista de valores (`fill([...])`) não diz de
 * qual registro eles vieram: fica `?`, ou `?:<chave>` com a chave que a tela tem
 * aberta, que pode não ser a do registro (um número, um código). Nesse caso:
 *
 *   - `t` é a impressão do registro que a tela tinha aberto no desenho. Se ela
 *     tem outro no Salvar, a página ficou para trás;
 *   - a prova de que os anexos mostrados são deste registro é estarem todos
 *     gravados nele agora.
 *
 * @internal parte do MadForm
 */
trait MadFormUploadList
{
    /** Finalidade do valor cifrado. */
    private static string $_listPurpose = 'upload-list';

    /** @var array<string, array<string,mixed>> lista desenhada neste render, por campo; vale quando o HTML é entregue. Não serializado. */
    private array $_renderingLists = [];

    /** @var array<string, array<string,mixed>> o que cada campo mandou neste Salvar (_readUploadList). Não serializado. */
    private array $_uploadLists = [];

    /** @var array<string, array<string,mixed>|null> anotação de antes da transação em curso. Não serializado. */
    private array $_listBefore = [];

    /** @var array<string,true> botões de anexo já anotados neste pedido (_noteAttached). Não serializado. */
    private array $_attachedNow = [];

    /** @var array<string,true> registros gravados por este formulário neste pedido. Não serializado. */
    private array $_recordsSaved = [];

    /** @var array<string,true> campos cuja página já passou a ser de um registro gravado neste pedido. Não serializado. */
    private array $_adoptedNow = [];

    /**
     * Anotação de antes de gravar um registro de que não se sabe se é o da
     * página: é dela que parte o próximo registro do mesmo pedido. Não serializado.
     *
     * @var array<string, array<string,mixed>>
     */
    private array $_listUnsure = [];

    /** O registro que a tela tinha aberto quando este pedido começou, em impressão ('' = nenhum). Não serializado. */
    private string $_screenRecord = '';

    /** @var array<string,true> campos com anexo tirado numa lista que não se sabe se é do registro gravado. Não serializado. */
    private array $_filesUnsure = [];

    /**
     * Anexos tirados na tela que continuam gravados, pelo que resolve: `submit` =
     * recarregar, tirar e salvar pelo envio; `reload` = recarregar e tirar;
     * `stay` = nada na tela. Não serializado.
     *
     * @var array<string,true>
     */
    private array $_filesKept = [];

    // ── Desenhar ─────────────────────────────────────────────────────────────

    /**
     * Chave do registro cujos anexos o campo `$name` desenha: o que foi aberto
     * neste pedido ou, num redesenho depois de uma ação, o último que o
     * formulário gravou ou abriu — desde que seja da tabela do registro do
     * campo. Null = cadastro novo.
     *
     * @internal chamado pela view do framework (multi-file-field)
     */
    public function uploadListParent(string $name, string $model = '', string $foreignKey = ''): int|string|null
    {
        return $this->_drawnRecord($name, false, null, $model, $foreignKey)[0];
    }

    /**
     * O estado da tela foi lido: anota o registro que ela tem aberto, quando
     * alguma lista precisa dele para saber se a página ficou para trás.
     *
     * @internal chamado por MadComponentHandler
     *
     * @param callable():(int|string|null) $record
     */
    public function screenOpened(callable $record): void
    {
        foreach ((array) ($this->_known[self::DECLARED]['ul'] ?? []) as $list) {
            if (isset($list['t'])) {
                $open = (string) $record();
                $this->_screenRecord = $open === '' ? '' : self::_print($open);

                return;
            }
        }
    }

    /**
     * O código da tela preencheu o formulário depois de ele ter sido desenhado:
     * com um registro (`$ref`), com um objeto que não é Model ou com uma lista
     * de valores. Os próximos desenhos partem daí.
     *
     * @param list<string> $names  campos preenchidos
     * @param object|null  $object o registro ou o objeto
     */
    private function _uploadsFilled(array $names, ?object $object, ?string $ref): void
    {
        foreach ((array) ($this->_known[self::DECLARED]['ul'] ?? []) as $name => $list) {
            if ($ref !== null) {
                unset($this->_known[self::DECLARED]['ul'][$name]['v'], $this->_known[self::DECLARED]['uo']);
            } else {
                if (in_array((string) $name, $names, true)) {
                    $this->_known[self::DECLARED]['ul'][$name]['v'] = 1;
                }
                if ($object !== null && ($key = self::_filledKey($object)) !== null) {
                    $this->_known[self::DECLARED]['uo'] = (string) $key;
                }
            }
        }
    }

    /** A chave do registro ou do objeto com que o formulário foi preenchido. */
    private static function _filledKey(object $source): int|string|null
    {
        if ($source instanceof Model) {
            return self::_existingKey($source);
        }
        $key = $source->{method_exists($source, 'getKeyName') ? $source->getKeyName() : 'id'} ?? null;

        return is_int($key) || (is_string($key) && $key !== '') ? $key : null;
    }

    /**
     * O valor cifrado que acompanha a lista desenhada, ou '' quando não dá para
     * cifrar (nada sai no Salvar).
     *
     * @internal chamado pela view do framework (multi-file-field)
     *
     * @param array<string,mixed>                              $props   onde o campo grava: mode, storage, model, foreignKey, pathColumn
     * @param list<array{0:string, 1:int|string|null}>         $files   [caminho, chave da linha] de cada anexo mostrado (nenhum, quando a leitura falhou)
     * @param int|string|null                                  $current registro aberto, segundo a tela
     */
    public function uploadListSeal(string $name, array $props, array $files, int|string|null $current = null): string
    {
        if ($name === '' || $this->_editorScope !== null) {
            return '';
        }

        $shown = [];
        foreach ($files as [$path, $rowKey]) {
            $print = self::_pathPrint($path);
            $shown[$print] ??= [];
            if ($rowKey !== null) {
                $shown[$print][] = self::_print((string) $rowKey);
            }
        }
        $of   = $this->_drawnRecord($name, ($props['mode'] ?? 'comma') !== 'table', $current, (string) ($props['model'] ?? ''), (string) ($props['foreignKey'] ?? ''))[1];
        $list = ['i' => bin2hex(random_bytes(6)), 'r' => $of === '' && $shown !== [] ? '?' : $of];
        if (str_starts_with($list['r'], '?') && $current !== null && $current !== '') {
            $list['t'] = self::_print((string) $current);
        }
        if ($this->_valueSet($name)) {
            $list['v'] = 1;
        }

        $this->_renderingLists[$name] = $list;
        try {
            return MadStateCrypt::encryptFor(self::$_listPurpose, $list + [
                'f' => $this->name,
                'n' => $name,
                'b' => self::_uploadTarget($props),
                'u' => MadDbFile::person(),
                'k' => $shown,
            ]);
        } catch (\Throwable) {
            return '';
        }
    }

    /** O HTML foi entregue: as listas desenhadas são as que a página mostra. */
    private function _uploadListsDelivered(): void
    {
        foreach ($this->_renderingLists as $name => $list) {
            $this->_openDeclared();
            $this->_known[self::DECLARED]['ul'][$name] = $list;
        }
        $this->_renderingLists = [];
        unset($this->_known[self::DECLARED]['at']);   // o botão de anexo volta vazio
    }

    /**
     * A ação trocou o formulário por outro (`$this->form = new MadForm(...)`), e
     * a página continua mostrando o que o anterior desenhou.
     *
     * @internal chamado por MadComponent::_getState()
     */
    public function keepUploadLists(self $before): void
    {
        foreach ((array) ($before->_known[self::DECLARED]['ul'] ?? []) as $name => $list) {
            if (!isset($this->_known[self::DECLARED]['ul'][$name])) {
                $this->_openDeclared();
                $this->_known[self::DECLARED]['ul'][$name] = $list;
            }
        }
        if ($this->_sourceRecord !== null && isset($this->_known[self::DECLARED]['ul']) && self::_recordRef($this->_sourceRecord) === null
            && ($key = self::_filledKey($this->_sourceRecord)) !== null) {
            $this->_known[self::DECLARED]['uo'] = (string) $key;
        }
        foreach ((array) ($before->_known[self::DECLARED]['at'] ?? []) as $name => $attached) {
            $this->_openDeclared();
            $this->_known[self::DECLARED]['at'][$name] ??= $attached;
        }
    }

    /** O valor que o campo desenha foi posto pelo código da tela com `fill([...])`? */
    private function _valueSet(string $name): bool
    {
        $list = $this->_known[self::DECLARED]['ul'][$name] ?? null;

        return $list !== null ? isset($list['v']) : isset($this->_assignedNow[$name]);
    }

    /**
     * Chave e impressão do registro que o campo desenha.
     *
     * @param bool            $column os anexos ficam na coluna do registro (e não em outra tabela)
     * @param int|string|null $screen registro aberto, segundo a tela
     * @return array{0:int|string|null, 1:string}
     */
    private function _drawnRecord(string $name, bool $column, int|string|null $screen, string $model = '', string $foreignKey = ''): array
    {
        $source = $this->_sourceRecord;
        // Anexos em outra tabela: só os do registro que é o pai deles.
        $parent = $column ? false : $this->_uploadsParent($name, $model, $foreignKey);
        if ($parent === null) {
            return [null, ''];
        }
        if ($parent !== false && $source instanceof Model) {
            $source = $this->_rowsParent($name, $this->_rowModel($model), $foreignKey)[0];
        } elseif ($parent !== false) {
            return [$parent, self::_recordPrint((string) ($this->_known[self::DECLARED]['up'][$name][2][1] ?? '?'), $parent)];
        }
        if ($source !== null) {
            $key = self::_filledKey($source);

            return [$key, $key === null ? '' : self::_recordPrint($source instanceof Model ? self::_recordHome($source) : '?', $key)];
        }

        if (!$column && isset($this->_known[self::DECLARED]['uo'])) {
            $key = $this->_known[self::DECLARED]['uo'];

            return $key === '' ? [null, ''] : [$key, self::_recordPrint('?', $key)];
        }

        // Na coluna, o valor posto pelo código da tela é do registro que ela tem aberto.
        $set = $column && $this->_valueSet($name);

        // A tabela do registro do campo: numa tela que grava dois cadastros, o
        // último gravado pode ser o outro.
        $home = strstr((string) ($this->_known[self::DECLARED]['ul'][$name]['r'] ?? ''), ':', true);
        foreach ($set ? [] : [self::SAVED, self::LOADED] as $entry) {
            $ref = (string) ($this->_known[$entry]['p'] ?? '');
            $of  = (string) ($this->_known[$entry]['b'] ?? '');
            $pos = strrpos($ref, '#');
            if ($of !== '' && $pos !== false && ($home === false || str_starts_with($home, '?') || $home === $of)) {
                $key   = substr($ref, $pos + 1);
                $noted = [$key, self::_recordPrint($of, $key)];
                $table = substr($ref, 0, $pos);
                $class = (string) ($this->_known[$entry]['c'] ?? $this->_known[self::ROWS_SAVED]['e'][RowOwner::name($table)][0] ?? '');

                return $column ? $noted : $this->_uploadsOfNoted($name, $model, $foreignKey, $noted, $class, $table);
            }
        }
        $key   = ($set ? null : $this->knownParent($name)) ?? ($column ? $screen : null);
        $noted = [$key, $key === null || $key === '' ? '' : self::_recordPrint('?', $key)];
        // É o registro que a página já mostra: continua sendo dele.
        if (!$column && $key !== null && is_string($home) && $home !== '' && self::_recordPrint($home, $key) === $this->_known[self::DECLARED]['ul'][$name]['r']) {
            $noted[1] = self::_recordPrint($home, $key);
        }

        return $column ? $noted : $this->_uploadsOfNoted($name, $model, $foreignKey, $noted, '', str_starts_with((string) $home, '?') ? RowOwner::ANY_TABLE : '');
    }

    // ── Salvar ───────────────────────────────────────────────────────────────

    /**
     * Lê o que cada Upload Múltiplo mandou e recusa o Salvar quando a página
     * mostra anexos de outro registro e a pessoa mexeu neles.
     *
     * Não há recusa quando a página era de cadastro novo, quando o registro
     * nasce neste Salvar, quando ele é de outra tabela (a tela que grava dois
     * cadastros), quando o dono da lista já foi gravado neste pedido nem quando
     * não se sabe de quem ela é, a não ser que a tela tenha trocado de registro
     * depois do desenho.
     */
    private function _confirmUploadLists(object $record): void
    {
        $this->_uploadLists = [];
        $exists = self::_existingKey($record) !== null;

        foreach ($this->_drawnUploads() as $name => $props) {
            $name = (string) $name;
            if (($props['type'] ?? '') !== 'multi-file' || empty($props['storage'])) {
                continue;
            }
            if ($exists && $this->_attachedElsewhere($name, $record)) {
                throw new UploadsOfAnotherRecord($name);
            }
            if ($this->_attachButtonKind($name, $props) === 1) {
                continue;
            }
            $list = $this->_readUploadList($name, $props);
            $list['same'] = $exists && self::_isRecord($list['r'], $record);
            // Cadastro novo, ou que nasce agora: a página passa a ser deste registro.
            // Dos que nascem no mesmo pedido, é do primeiro.
            $list['adopt'] = !$list['same'] && (!$exists || $list['r'] === '') && !isset($this->_adoptedNow[$name]);
            $list['other'] = !$list['same'] && !$list['adopt'] && $list['r'] !== null;
            if ($list['other'] && str_starts_with($list['r'], '?')) {
                $moved = $list['t'] !== null && $this->_screenRecord !== '' && $this->_screenRecord !== $list['t'];
                $list['same']  = $list['certain'] && ($list['k'] !== [] || !$moved) && $this->_allStoredHere($name, $props, $record, $list['k']);
                $list['other'] = !$list['same'] && $moved;
            }
            $this->_uploadLists[$name] = $list;

            if ($exists && $list['other'] && $list['touched']
                && self::_isOfTable($list['r'], $record) && !isset($this->_recordsSaved[$list['r']])) {
                throw new UploadsOfAnotherRecord($name);
            }
        }
    }

    /**
     * Os anexos `$shown` estão todos gravados neste registro agora?
     *
     * @param array<string,mixed>        $props
     * @param array<string, list<string>> $shown impressão do caminho => impressões das chaves das linhas
     */
    private function _allStoredHere(string $name, array $props, object $record, array $shown): bool
    {
        if ($shown === []) {
            return true;
        }
        $here = [];
        if (($props['mode'] ?? 'comma') === 'table') {
            if (($props['storage'] ?? '') !== 'disk') {
                return false;
            }
            $model  = $props['model'];
            $column = $props['pathColumn'];
            foreach ($model::where($props['foreignKey'], self::_existingKey($record))->get() as $row) {
                $here[self::_pathPrint((string) $row->$column)][] = self::_print((string) $row->getKey());
            }
        } else {
            foreach (explode(',', array_key_exists($name, $record->getAttributes()) ? (string) $record->$name : '') as $path) {
                $here[self::_pathPrint(trim($path))] = [];
            }
        }
        foreach ($shown as $print => $keys) {
            if (!isset($here[$print]) || array_diff($keys, $here[$print]) !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * O botão `$name` manda um arquivo que ele já gravou em outro registro da
     * mesma tabela, e não neste? Não conta o registro gravado neste mesmo
     * pedido: a tela que grava dois põe o arquivo nos dois.
     */
    private function _attachedElsewhere(string $name, object $record): bool
    {
        $noted = (array) ($this->_known[self::DECLARED]['at'][$name] ?? []);
        $sent  = $noted === [] ? [] : self::_sentPrints($name);
        $here  = [];
        $other = [];
        foreach ($noted as $of => $prints) {
            if (self::_isRecord((string) $of, $record)) {
                $here = (array) $prints;
            } elseif (self::_isOfTable((string) $of, $record) && !isset($this->_recordsSaved[$of])) {
                $other = [...$other, ...(array) $prints];
            }
        }

        return array_diff(array_intersect($sent, $other), $here) !== [];
    }

    /**
     * Anota os arquivos que o botão `$name` tem agora e que estão gravados em `$record`.
     *
     * @param array<int,string> $prints impressão de cada arquivo deste pedido (_sentFiles)
     */
    private function _noteAttached(string $name, object $record, array $prints): void
    {
        $this->_openDeclared();
        if (!isset($this->_attachedNow[$name])) {
            unset($this->_known[self::DECLARED]['at'][$name]);   // só os registros do último Salvar
            $this->_attachedNow[$name] = true;
        }
        if ($sent = array_values(array_unique(array_map(self::_print(...), array_filter($prints))))) {
            $of = self::_recordPrint(self::_recordHome($record), (string) self::_existingKey($record));
            $this->_known[self::DECLARED]['at'][$name][$of] = $sent;
        }
    }

    /** @return list<string> impressão de cada arquivo que o campo mandou neste pedido */
    private static function _sentPrints(string $name): array
    {
        $out = [];
        foreach ((array) ($_FILES[$name]['tmp_name'] ?? []) as $i => $tmp) {
            if (is_string($tmp) && $tmp !== '' && is_file($tmp)) {
                $out[] = self::_print(self::_uploadPrint((string) ($_FILES[$name]['name'][$i] ?? ''), $tmp));
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * O que o campo `$name` mandou, com o que se sabe da página:
     *
     *  - `i`, `r`, `t`, `g`, `w`, `c`: ver o cabeçalho; `r` null = não se sabe;
     *  - `k`: os anexos que a página mostrava (null = sem prova);
     *  - `kept`: impressão => caminho dos que voltaram;
     *  - `certain`: há prova, e a página não mostra nada que não se conheça;
     *  - `touched`: a pessoa pôs ou tirou anexo.
     *
     * @param  array<string,mixed> $props
     * @return array<string,mixed>
     */
    private function _readUploadList(string $name, array $props): array
    {
        $last = $this->_known[self::DECLARED]['ul'][$name] ?? [];
        $note = $this->_listUnsure[$name] ?? $last;
        $seal = $this->_openUploadSeal($name, $props);
        $kept = [];
        foreach (self::_keptPaths($name) as $path) {
            $kept[self::_pathPrint($path)] = $path;
        }

        $list = [
            'i' => $note['i'] ?? '', 'r' => $note['r'] ?? null, 't' => $note['t'] ?? null,
            'k' => null, 'g' => [], 'w' => $last['w'] ?? null, 'c' => isset($note['c']),
        ];
        if ($seal !== null) {
            $current = ($note['i'] ?? null) === $seal['i'];
            $list = [
                'i' => $seal['i'],
                'r' => $current ? $note['r'] : $seal['r'],
                't' => $current ? ($note['t'] ?? null) : ($seal['t'] ?? null),
                'k' => $current && isset($note['k']) ? $note['k'] : $seal['k'],
                'g' => $current ? ($note['g'] ?? []) + (isset($note['c']) ? array_fill_keys(array_keys($seal['k']), 1) : []) : [],
                'c' => $current && isset($note['c']),
            ] + $list;
        }

        $unknown = array_diff_key($kept, $list['k'] ?? [], $list['g']);
        $gone    = array_diff_key($list['k'] ?? [], $kept);

        return $list + [
            'kept'    => $kept,
            'certain' => $list['k'] !== null && $unknown === [],
            'touched' => self::_hasNewFiles($name) || ($seal !== null && ($unknown !== [] || $gone !== [])),
        ];
    }

    /**
     * O valor cifrado deste campo, se vale para ele: desta finalidade, desta
     * pessoa, deste formulário e campo, e gravando no mesmo lugar.
     *
     * @param  array<string,mixed> $props
     * @return array<string,mixed>|null
     */
    private function _openUploadSeal(string $name, array $props): ?array
    {
        $token = is_array($_POST['__mad_upload_list'] ?? null) ? ($_POST['__mad_upload_list'][$name] ?? null) : null;
        if (!is_string($token) || $token === '') {
            return null;
        }
        // decryptFor() aceita token sem finalidade, como o estado da tela.
        if ((MadStateCrypt::decrypt($token, null, true)['_p'] ?? null) !== self::$_listPurpose) {
            return null;
        }
        $seal = MadStateCrypt::decryptFor(self::$_listPurpose, $token);
        foreach (['f' => $this->name, 'n' => $name, 'b' => self::_uploadTarget($props), 'u' => MadDbFile::person()] as $part => $expected) {
            if ($seal === null || ($seal[$part] ?? null) !== $expected) {
                return null;
            }
        }

        return is_string($seal['i'] ?? null) && is_string($seal['r'] ?? null) && is_array($seal['k'] ?? null) ? $seal : null;
    }

    /**
     * Dos anexos gravados neste registro, os que a pessoa tirou.
     *
     * @param  array<int, array{0:string, 1:int|string|null}> $stored [caminho, chave da linha]
     * @return array<int,true> posições em `$stored`
     */
    private function _takenOff(string $name, array $stored): array
    {
        $list  = $this->_uploadLists[$name] ?? null;
        $taken = [];
        if ($list === null || $list['adopt'] || $list['other']) {
            return [];
        }
        if ($list['same']) {
            unset($this->_filesUnsure[$name]);
        } elseif ($list['r'] !== null) {
            // Não se sabe se a lista é deste registro: não sai nada.
            if (array_diff_key($list['k'] ?? [], $list['kept']) !== []) {
                $this->_filesUnsure[$name] = true;
            }

            return [];
        }

        // Sem prova, os que voltaram ainda dizem o que falta — só para avisar.
        $shown = $list['k'];
        if ($shown === null && $list['kept'] !== []) {
            $known = array_map(self::_pathPrint(...), array_map('strval', array_keys((array) ($this->_known[$name]['k'] ?? []))));
            $shown = array_diff_key($list['kept'], array_flip($known)) === [] ? array_fill_keys($known, []) : null;
        }
        foreach ($shown === null ? [] : $stored as $i => [$path, $rowKey]) {
            $print = self::_pathPrint($path);
            if (!isset($shown[$print]) || isset($list['kept'][$print])) {
                continue;
            }
            // Com nome fixo, o caminho pode ser agora de outra linha.
            $row = $shown[$print] === [] || $rowKey === null || in_array(self::_print((string) $rowKey), $shown[$print], true);
            if ($list['same'] && $list['certain'] && $row) {
                $taken[$i] = true;
            } else {
                $this->_filesKept['reload'] = true;
            }
        }

        return $taken;
    }

    /**
     * Anexos que a página ainda mostra e que não estão mais gravados neste
     * registro: caminho => nome que o campo exibia. Uma vez só por página.
     *
     * @param  array<string,true> $alive caminhos gravados
     * @return array<string,string>
     */
    private function _missingFiles(string $name, array $alive): array
    {
        $list  = $this->_uploadLists[$name] ?? null;
        $out   = [];
        $alive = array_flip(array_map(self::_pathPrint(...), array_map('strval', array_keys($alive))));
        foreach ($list !== null && $list['same'] ? array_intersect_key($list['kept'], $list['k'] ?? []) : [] as $print => $path) {
            if (!isset($alive[$print])) {
                $label      = $this->_known[$name]['k'][$path] ?? '';
                $out[$path] = is_string($label) && $label !== '' ? $label : self::_storedFileLabel($path);
            }
        }

        return $out;
    }

    /**
     * Os anexos que a página continua mostrando depois deste Salvar, entre os
     * gravados. Quando nada pôde sair, também os que ela mostrava.
     *
     * @param  list<string> $alive caminhos gravados
     * @return list<string>
     */
    private function _stillShown(string $name, array $alive): array
    {
        $list = $this->_uploadLists[$name] ?? null;
        if ($list !== null && $list['same'] && $list['certain']) {
            return array_values(array_filter($alive, static fn (string $path): bool => isset($list['kept'][self::_pathPrint($path)])));
        }

        return array_values(array_intersect($alive, array_map('strval', array_keys((array) ($this->_known[$name]['k'] ?? [])))));
    }

    /** A página é do registro que está sendo gravado (ou não se sabe de qual é)? */
    private function _isPageRecord(string $name): bool
    {
        $list = $this->_uploadLists[$name] ?? null;

        return $list === null || !$list['other'];
    }

    /**
     * Arquivos que esta página já gravou neste registro sem ter sido avisada:
     * caminho => impressões.
     *
     * @param  list<string> $alive
     * @return array<string, list<string>>
     */
    private function _filesUntold(string $name, object $record, array $alive): array
    {
        $noted = $this->_uploadLists[$name]['w'] ?? null;
        $out   = [];
        if (is_array($noted) && self::_isRecord($noted['r'] ?? null, $record)) {
            foreach ($alive as $path) {
                if (isset($noted['a'][self::_pathPrint($path)])) {
                    $out[$path] = array_values($noted['a'][self::_pathPrint($path)]);
                }
            }
        }

        return $out;
    }

    /**
     * Arquivo que esta página gravou sem ficar sabendo, e que ela não mandou
     * agora: a pessoa o tirou do campo. Ele continua gravado, e ela é avisada.
     *
     * @param  array<string, list<string>> $untold
     * @param  array<int,string>           $sent   impressões dos arquivos deste pedido
     * @return array<string, list<string>> os que a página ainda tem
     */
    private function _untoldStillHeld(string $name, array $untold, array $sent): array
    {
        foreach ($untold as $path => $prints) {
            $untold[$path] = array_values(array_intersect($prints, $sent));
            if ($untold[$path] === []) {
                unset($untold[$path]);
                $this->_filesKept[($this->_uploadLists[$name]['k'] ?? null) === null ? 'submit' : 'reload'] = true;
            }
        }

        return $untold;
    }

    /**
     * A página vai saber que este arquivo está gravado: sai dos que ela não sabe.
     *
     * @param  array<string, list<string>> $untold
     * @return string|null o caminho em que ele está
     */
    private static function _tellFile(array &$untold, string $print, ?string $path): ?string
    {
        foreach ($path === null ? array_keys($untold) : [$path] as $key) {
            $at = array_search($print, $untold[$key] ?? [], true);
            if ($at !== false) {
                array_splice($untold[$key], $at, 1);
                if ($untold[$key] === []) {
                    unset($untold[$key]);
                }

                return (string) $key;
            }
        }

        return null;
    }

    /**
     * Anota como a página ficou depois deste Salvar.
     *
     * @param list<array{0:string, 1:int|string|null}> $told   gravados que a resposta conta à página: [caminho, chave da linha]
     * @param array<string, list<string>>              $untold gravados que ela não fica sabendo: caminho => impressões
     * @param array<string,string>                     $missing o que ela ainda mostra e outra tela já removeu (_missingFiles)
     */
    private function _noteUploadList(string $name, object $record, array $told, array $untold, array $missing): void
    {
        $list = $this->_uploadLists[$name] ?? null;
        if ($list === null || !$this->_isPageRecord($name)) {
            return;
        }

        $of   = self::_recordPrint(self::_recordHome($record), (string) self::_existingKey($record));
        $note = ['i' => $list['i'], 'r' => $list['adopt'] || $list['same'] ? $of : $list['r']];
        $k    = $list['k'];
        $g    = $list['g'];
        if ($k === null) {   // sem a lista neste pedido: a página mostra o que mostrava
            $k = $this->_known[self::DECLARED]['ul'][$name]['k'] ?? null;
            $g = $this->_known[self::DECLARED]['ul'][$name]['g'] ?? [];
        }
        if ($list['adopt'] && $list['r'] !== null && $list['r'] !== '') {
            $g += array_fill_keys(array_keys(($k ?? []) + $list['kept']), 1);   // anexos do registro de origem
            $k  = [];
            $note['c'] = 1;
        } elseif ($list['k'] !== null) {
            $here = array_intersect_key($k, $list['kept']);
            $g   += array_fill_keys(array_map(self::_pathPrint(...), array_map('strval', array_keys($missing))), 1);
            $k    = array_diff_key($here, $g);
        }
        foreach ($k === null ? [] : $told as [$path, $rowKey]) {
            $k[self::_pathPrint($path)][] = self::_print((string) $rowKey);
            unset($g[self::_pathPrint($path)]);
        }
        $note += array_filter(['k' => $k, 'g' => $g ?: null, 'c' => $list['c'] ?: null], static fn ($v): bool => $v !== null);
        if (!$list['adopt'] && !$list['same'] && $list['t'] !== null) {
            $note['t'] = $list['t'];
        }
        if ($untold) {
            $note['w'] = ['r' => $of, 'a' => array_combine(array_map(self::_pathPrint(...), array_map('strval', array_keys($untold))), array_values($untold))];
        }

        $this->_openDeclared();
        $first = !array_key_exists($name, $this->_listBefore);
        if ($first) {
            $this->_listBefore[$name] = $this->_known[self::DECLARED]['ul'][$name] ?? null;
        }
        if ($list['adopt'] || $list['same']) {
            unset($this->_listUnsure[$name]);
        } else {
            $this->_listUnsure[$name] ??= $this->_known[self::DECLARED]['ul'][$name] ?? [];
        }
        $this->_known[self::DECLARED]['ul'][$name] = $note;
        if ($list['adopt']) {
            $this->_adoptedNow[$name] = true;
        }

        $connection = $this->_transactingConnection($record);
        if ($connection === null || !method_exists($connection, 'afterRollBack')) {
            unset($this->_listBefore[$name]);
        } elseif ($first) {
            try {
                $connection->afterRollBack(function () use ($name): void {
                    if (($this->_listBefore[$name] ?? null) === null) {
                        unset($this->_known[self::DECLARED]['ul'][$name]);
                    } else {
                        $this->_known[self::DECLARED]['ul'][$name] = $this->_listBefore[$name];
                    }
                    unset($this->_listBefore[$name], $this->_adoptedNow[$name]);
                });
                $this->_afterCommit($record, function () use ($name): void {
                    unset($this->_listBefore[$name]);
                });
            } catch (\Throwable) {
                unset($this->_listBefore[$name]);
            }
        }
    }

    /**
     * Conta à página os arquivos gravados (_announceSavedFiles). Numa tela que
     * grava dois registros, o campo fica com os do registro da página, e a
     * página só ouve a primeira resposta sobre cada arquivo.
     *
     * @param list<array<string,mixed>> $files
     */
    private function _announceUploads(string $name, array $files, object $record): void
    {
        $list = $this->_uploadLists[$name] ?? null;
        if ($files !== [] && $list !== null && ($list['same'] || $list['adopt'])) {
            $this->_afterCommit($record, function () use ($name): void {
                $this->_pendingFlOps = array_values(array_filter(
                    $this->_pendingFlOps,
                    static fn (array $op): bool => $op['op'] !== 'files_saved' || $op['field'] !== $name
                ));
            });
        }
        $this->_announceSavedFiles($name, $files, $record);
    }

    /**
     * Tira do disco o arquivo da linha que saiu — a não ser que ela continue no
     * banco (exclusão lógica) ou que outra linha da tabela use o mesmo caminho,
     * como depois de duplicar.
     */
    private function _discardUploadOf(object $row, string $column, string $path, bool $rowLeft = true): void
    {
        if ($row instanceof Model) {
            if (($rowLeft && $row->newQueryWithoutScopes()->whereKey($row->getKey())->exists()) || $this->_storedPathInUse($row, $column, $path)) {
                return;
            }
        }
        $this->_discardFile($path, $row);
    }

    /** O aviso dos anexos tirados na tela que continuam gravados, ou null. */
    private function _filesKeptOp(): ?array
    {
        if ($this->_filesUnsure !== []) {
            $this->_filesKept['reload'] = true;
            $this->_filesUnsure = [];
        }
        if ($this->_filesKept === []) {
            return null;
        }
        $advice = isset($this->_filesKept['submit']) ? 'files_kept_submit' : (isset($this->_filesKept['reload']) ? 'files_kept_reload' : '');
        $this->_filesKept = [];

        return [
            'op'      => 'alert',
            'type'    => 'warning',
            'title'   => mad_t('mad.detail.files_kept_title'),
            'message' => mad_t('mad.detail.files_kept') . ($advice !== '' ? ' ' . mad_t('mad.detail.' . $advice) : ''),
        ];
    }

    // ── Impressões ───────────────────────────────────────────────────────────

    private static function _print(string $value): string
    {
        return substr(sha1($value), 0, 16);
    }

    /**
     * Impressão de um caminho como a página o recebe e devolve: os bytes fora de
     * UTF-8 vão trocados na configuração do campo.
     */
    private static function _pathPrint(string $path): string
    {
        return self::_print(mb_check_encoding($path, 'UTF-8') ? $path : (string) json_decode((string) json_encode($path, JSON_INVALID_UTF8_SUBSTITUTE)));
    }

    /** @return list<string> caminhos que o campo mandou como mantidos */
    private static function _keptPaths(string $name): array
    {
        $kept = is_array($_POST['__mad_existing_files'] ?? null) ? ($_POST['__mad_existing_files'][$name] ?? []) : [];

        return array_values(array_filter(array_map('strval', array_filter((array) $kept, 'is_scalar')), static fn (string $v): bool => $v !== ''));
    }

    private static function _hasNewFiles(string $name): bool
    {
        foreach ((array) ($_FILES[$name]['tmp_name'] ?? []) as $tmp) {
            if (is_string($tmp) && $tmp !== '') {
                return true;
            }
        }

        return false;
    }

    /** A tabela de um registro: conexão, banco e nome. '' = não deu para saber. */
    private static function _recordHome(object $record): string
    {
        try {
            $connection = $record->getConnection();

            return self::_print(implode("\0", [(string) $connection->getName(), (string) $connection->getDatabaseName(), $connection->getTablePrefix() . $record->getTable()]));
        } catch (\Throwable) {
            return '';
        }
    }

    private static function _recordPrint(string $home, int|string $key): string
    {
        return $home . ':' . self::_print((string) $key);
    }

    /**
     * `$print` é este registro? Com a tabela em aberto (`?`), basta a chave.
     */
    private static function _isRecord(?string $print, object $record): bool
    {
        $key = self::_existingKey($record);

        return $print !== null && $key !== null && self::_isOfTable($print, $record)
            && str_ends_with($print, ':' . self::_print((string) $key));
    }

    private static function _isOfTable(?string $print, object $record): bool
    {
        $home = strstr((string) $print, ':', true);

        return $home === '?' || ($home !== false && $home !== '' && $home === self::_recordHome($record));
    }

    /**
     * Onde o campo grava, em impressão: modo, armazenamento, tabela dos anexos,
     * chave estrangeira e coluna do caminho.
     *
     * @param array<string,mixed> $props
     */
    private static function _uploadTarget(array $props): string
    {
        $table = '';
        if (($props['mode'] ?? 'comma') === 'table') {
            try {
                $table = self::_recordHome(new ($props['model'])());
            } catch (\Throwable) {
                $table = '';
            }
        }

        return self::_print(implode("\0", [(string) ($props['mode'] ?? 'comma'), (string) ($props['storage'] ?? ''), $table, (string) ($props['foreignKey'] ?? ''), (string) ($props['pathColumn'] ?? '')]));
    }
}
