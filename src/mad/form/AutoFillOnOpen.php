<?php

namespace Mad\Form;

use Illuminate\Database\Eloquent\Model;

/**
 * AutoFillOnOpen — os destinos do `<fill>` que o formulário de edição preenche ao abrir.
 *
 * O `<fill>` de um combo só rodava quando alguém trocava a escolha. No registro
 * salvo, o destino que é coluna da tabela já vem do banco; o que NÃO é coluna
 * (um campo da tela, como o "Modelo" que só mostra o tipo do registro escolhido
 * no combo) abria vazio, e uma condição que o lê (`visible-when="{vtipomodelo}
 * != '01'"`) escondia a aba no registro salvo (fórum #528).
 *
 * ## A regra
 *
 * Só no formulário que carregou um registro (edição), só com o combo escolhido
 * e sendo ele coluna desse registro, e só os destinos que o registro não tem: coluna gravada nunca é preenchida
 * por cima, nem quando está vazia — vazio também é o que foi salvo. O navegador
 * busca o preenchimento pelo mesmo caminho da troca do combo e só escreve em
 * campo vazio.
 */
final class AutoFillOnOpen
{
    /**
     * @param array<int, array<string, mixed>> $fills  Os `<fill>` do combo (prop `auto-fill`).
     * @param object|null                      $record Registro carregado no formulário (MadForm::getSourceRecord()).
     * @param string                           $combo  Nome do combo.
     * @param string                           $value  Valor escolhido no combo.
     *
     * @return list<string> Nomes dos campos a preencher ao abrir.
     */
    public static function fields(array $fills, ?object $record, string $combo, string $value): array
    {
        if ($record === null || $value === '' || $fills === []) {
            return [];
        }
        $attrs = $record instanceof Model ? $record->getAttributes() : get_object_vars($record);
        // O combo tem de ser coluna do próprio registro: combo de linha de
        // detalhe (Lista de itens, Detail Form) tem os seus destinos na linha,
        // e a linha salva não é preenchida por cima.
        if (!array_key_exists($combo, $attrs)) {
            return [];
        }
        $out = [];
        foreach ($fills as $fill) {
            $field = is_array($fill) ? trim((string) ($fill['field'] ?? '')) : '';
            // `rel->campo` é preenchido pela relação; `[]` e nome de outro sub-form
            // não são campos simples do formulário.
            if ($field === '' || $field === $combo || str_contains($field, '->') || !preg_match('/^[A-Za-z_]\w*$/', $field)) {
                continue;
            }
            if (array_key_exists($field, $attrs) || in_array($field, $out, true)) {
                continue;
            }
            $out[] = $field;
        }
        return $out;
    }
}
