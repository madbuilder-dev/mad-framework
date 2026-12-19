<?php

namespace Mad\Form;

use Mad\Http\MadStateCrypt;

/**
 * Configuração do "Duplicar" do formulário (`<mad-btn duplicate>`, fórum #614).
 *
 * O render cifra o `model`, `mark`, `reset` e `with` do botão (token de serviço,
 * finalidade própria) e o clique manda só o token. Assim o navegador não escolhe
 * o Model nem as colunas: um token forjado ou de outro botão não decifra.
 */
final class MadFormDuplicate
{
    /** Finalidade do token: não serve para outro consumidor (cep, combo…). */
    public const PURPOSE = 'form-duplicate';

    /**
     * O atributo do botão: `data-mad-click="onMadFormDuplicate('<token>')"`.
     *
     * @param array<string, string> $cfg  model, mark, reset (csv), with (csv)
     */
    public static function attr(array $cfg): string
    {
        $model = trim((string) ($cfg['model'] ?? ''));
        if ($model === '') {
            \Illuminate\Support\Facades\Log::warning(
                '<mad-btn duplicate> sem model= — informe o Model do formulário (ex.: model="Pedido"); o botão não copia nada.'
            );
        }
        // A tela que renderiza o botão vai no token: no clique, o formulário só
        // aceita o token que ele mesmo emitiu (um botão de outra tela não copia).
        $tela  = \Mad\Component\MadRenderContext::getComponent();
        $token = MadStateCrypt::encryptFor(self::PURPOSE, [
            'model'  => $model,
            'screen' => $tela !== null ? get_class($tela) : '',
            'mark'   => trim((string) ($cfg['mark'] ?? '')),
            'reset'  => self::names((string) ($cfg['reset'] ?? '')),
            'with'   => self::names((string) ($cfg['with'] ?? '')),
        ]);

        return 'data-mad-click="onMadFormDuplicate(\'' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '\')"';
    }

    /**
     * O que o token diz, já conferido: model existente (Model do app), colunas e
     * relações em forma de identificador. Null = token inválido, de outra
     * finalidade ou com model que não existe.
     *
     * @return array{model:string, mark:string, reset:list<string>, with:list<string>}|null
     */
    public static function read(string $token): ?array
    {
        $p = MadStateCrypt::decryptFor(self::PURPOSE, $token);
        if (!is_array($p)) {
            return null;
        }
        try {
            $model = ModelOptionsLoader::resolveModelClass((string) ($p['model'] ?? ''));
        } catch (\Throwable) {
            return null;   // model que não existe no app: o token não serve
        }
        if ($model === '' || !class_exists($model) || !is_subclass_of($model, \Illuminate\Database\Eloquent\Model::class)) {
            return null;
        }

        return [
            'model'  => $model,
            'screen' => (string) ($p['screen'] ?? ''),
            'mark'  => (string) ($p['mark'] ?? ''),
            'reset' => self::names(is_array($p['reset'] ?? null) ? implode(',', $p['reset']) : (string) ($p['reset'] ?? '')),
            'with'  => self::names(is_array($p['with'] ?? null) ? implode(',', $p['with']) : (string) ($p['with'] ?? '')),
        ];
    }

    /** csv → lista de identificadores únicos ("codigo, numero" → ['codigo','numero']). */
    private static function names(string $csv): array
    {
        $out = [];
        foreach (explode(',', $csv) as $part) {
            $name = trim($part);
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) === 1 && !in_array($name, $out, true)) {
                $out[] = $name;
            }
        }

        return $out;
    }
}
