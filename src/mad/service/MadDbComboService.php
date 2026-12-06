<?php

namespace Mad\Service;

use Mad\Component\MadComponent;
use Mad\Form\ModelOptionsLoader;
use Mad\Form\OptionsLoadError;
use Mad\Http\MadStateCrypt;

/**
 * MadDbComboService — endpoint AJAX para recarregar options de dbcombo-field.
 *
 * Usado pelo depends-on: quando o campo pai muda, o JS chama este endpoint
 * para carregar as options filtradas do campo filho. Tambem atende o refresh
 * das dbcombos internas do <mad-quick-form> (token com flag `full` — lista
 * completa, sem filtro de coluna, recarregada na abertura do popover).
 *
 * SEGURANCA: a config da query (model, database, key, display, order, column)
 * NUNCA vem do cliente. Ela e criptografada server-side no render
 * do dbcombo-field via MadStateCrypt::encrypt() e embutida no DOM como token
 * opaco em data-mad-dep-token. O cliente envia apenas { token, value }.
 *
 * Destaque das opções (`<mad-option-highlights>`): as regras vêm no token
 * (`highlights`) e a resposta leva só a MARCA já calculada das opções que
 * casam — em `marks` (chave => marca) ao lado do mapa `options` da cascata, e
 * em `hl` de cada item da lista completa. Quem lê `options` como sempre leu
 * não percebe; token sem regras devolve a resposta de sempre.
 *
 * Estende MadComponent apenas pelo contrato do dispatcher (MadAppController
 * so roda subclasses); o unico entry point e o metodo estatico via ?static=1.
 *
 * Chamado via: /app/MadDbComboService/load?static=1
 */
class MadDbComboService extends MadComponent
{
    public static function load(array $param = []): void
    {
        $token = (string) ($param['token'] ?? '');
        $value = (string) ($param['value'] ?? '');

        $options = [];
        $marks   = []; // chave da opção => marca do destaque (só com regras no token)
        $images  = []; // chave da opção => endereço da imagem (só com `image_column` no token)
        // Aviso da falha (só com APP_DEBUG; ver \Mad\Form\OptionsLoadError). O
        // combo filho continua vazio, mas o motivo vai para o log — antes o catch
        // engolia tudo e a cascata "não carregava" sem rastro (fórum #41).
        $error = null;

        if ($token !== '') {
            $config = MadStateCrypt::decryptFor('db-combo', $token);
            if (is_array($config)) {
                $database = (string)($config['database'] ?? (config('mad.main_database') ?: config('database.default', 'default')));
                $model    = (string)($config['model']    ?? '');
                $key      = (string)($config['key']      ?? 'id');
                $display  = (string)($config['display']  ?? 'nome');
                $order    = (string)($config['order']    ?? '');
                // Token antigo não traz a direção → asc, idêntico ao de antes.
                $orderDir = (string)($config['order_dir'] ?? 'asc');
                $column   = (string)($config['column']   ?? '');

                // Modo lista-completa: token cunhado pelo quick-form
                // (MadNoResultsHelper) com flag `full` — recarrega TODAS as
                // options na abertura do popover. Fail-closed: token de cascata
                // sem `column` (legado/malformado) segue devolvendo [], a
                // ausencia de column NAO destrava o modo full.
                $isFull = !empty($config['full']);

                if ($model !== '' && ($isFull || ($column !== '' && $value !== ''))) {
                    try {
                        // F5: builder-native — filtro depends-on direto no Query Builder.
                        $__m = class_exists($model) ? $model : ModelOptionsLoader::resolveModelClass($model);
                        $__q = $__m::query();
                        if ($isFull) {
                            if (!empty($config['filters']) && is_array($config['filters'])) {
                                \Mad\Database\QuerySource::applyArrayFilters($__q, $config['filters']);
                            }
                        } else {
                            // Regra de carregamento do combo (`:filters`), cunhada
                            // no token server-side: o recarregamento da cascata
                            // aplica o MESMO filtro do 1º render. Sem isto, trocar
                            // o pai trazia de volta as linhas que a regra exclui.
                            if (! empty($config['filters']) && is_array($config['filters'])) {
                                \Mad\Database\QuerySource::applyArrayFilters($__q, $config['filters']);
                            }
                            $__q->where($column, '=', $value);
                        }
                        $missing = [];
                        $hlMarks = [];
                        $hlEach  = \Mad\Form\OptionHighlights::collector(
                            \Mad\Form\OptionHighlights::normalize($config['highlights'] ?? []),
                            $hlMarks
                        );
                        // Imagem de cada opção (`image-column`, fórum #275).
                        $imgMap  = [];
                        $imgEach = \Mad\Form\OptionImages::collector(\Mad\Form\OptionImages::column($config['image_column'] ?? ''), $imgMap);
                        $items = ModelOptionsLoader::itemsFromQuery($__q, $key, $display, $order ?: null, $orderDir, $missing, \Mad\Form\OptionImages::each($hlEach, $imgEach));
                        $error = OptionsLoadError::handleMissing($missing, 'mad-dbcombo-field (recarga)', [
                            'model' => $model, 'database' => $database, 'display' => $display, 'order_by' => $order,
                        ]);
                        if ($isFull) {
                            // Lista ordenada, nao mapa: chave numerica em JSON
                            // vira objeto cujo Object.keys itera inteiros em
                            // ordem crescente — perderia o order_by.
                            $options = [];
                            foreach (($items ?: []) as $k => $v) {
                                $option = ['value' => (string)$k, 'label' => (string)$v];
                                if (isset($hlMarks[(string)$k])) {
                                    $option['hl'] = $hlMarks[(string)$k];
                                }
                                if (isset($imgMap[(string)$k])) {
                                    $option['img'] = $imgMap[(string)$k];
                                }
                                $options[] = $option;
                            }
                        } else {
                            $options = $items;
                            $marks   = $hlMarks;
                            $images  = $imgMap;
                        }
                    } catch (\Throwable $e) {
                        $options = [];
                        $marks   = [];
                        $images  = [];
                        $error = OptionsLoadError::handle($e, 'mad-dbcombo-field (recarga)', [
                            'model' => $model, 'database' => $database, 'display' => $display, 'order_by' => $order,
                        ]);
                    }
                }
            }
        }

        header('Content-Type: application/json');
        $payload = ['options' => $options];
        if ($marks !== []) {
            // Objeto, não lista: chave numérica em sequência viraria array no JSON.
            $payload['marks'] = (object) $marks;
        }
        if ($images !== []) {
            $payload['images'] = (object) $images;
        }
        if ($error !== null) {
            $payload['error'] = $error;
        }
        echo json_encode($payload);
    }

    /**
     * Hierarquia (`parent-column`, fórum #492): um nível da árvore, a busca com
     * o caminho dos pais, ou a abertura com o caminho até o valor do campo.
     *
     * O navegador manda o token do campo (`data-mad-tree`, finalidade
     * `db-tree`) e só dados: `op` (children|search|open), `parent` (o item
     * aberto), `page`, `q` (busca), `reveal` (o valor do campo) e `depValue`
     * (o valor do campo pai, na cascata). A consulta, as colunas e o filtro
     * vêm do token (\Mad\Form\TreeOptions); o texto da busca vai como
     * parâmetro do LIKE, nunca no SQL.
     *
     * Chamado via: /app/services/db-combo/tree?static=1
     */
    public static function tree(array $param = []): void
    {
        $out   = ['items' => [], 'more' => false];
        $error = null;
        $tree  = \Mad\Form\TreeOptions::fromToken((string) ($param['token'] ?? ''), (string) ($param['depValue'] ?? ''));
        if ($tree !== null) {
            $page = is_numeric($param['page'] ?? null) ? (int) $param['page'] : 0;
            try {
                $out = match ((string) ($param['op'] ?? 'children')) {
                    'search' => $tree->search((string) ($param['q'] ?? ''), $page),
                    'open'   => $tree->open((string) ($param['reveal'] ?? '')),
                    default  => $tree->children((string) ($param['parent'] ?? ''), $page),
                };
            } catch (\Throwable $e) {
                $out = ['items' => [], 'more' => false];
                // O texto da busca e os valores da consulta não vão para o log:
                // o SQL sai com os valores mascarados.
                $error = OptionsLoadError::handle(
                    new \RuntimeException(\Mad\Ui\MadErrorRedactor::describeWithoutValues($e)),
                    'mad-dbcombo-field (árvore)',
                    ['model' => 'hierarquia', 'display' => '', 'order_by' => '']
                );
            }
        }

        header('Content-Type: application/json');
        if ($error !== null) {
            $out['error'] = $error;
        }
        echo json_encode($out);
    }

    /** Nunca renderiza — endpoint estatico puro. */
    protected function view(): string|array
    {
        return '';
    }
}
