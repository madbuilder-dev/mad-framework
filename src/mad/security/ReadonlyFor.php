<?php

namespace Mad\Security;

/**
 * "Somente leitura para" (fórum #496): `readonly-groups` e `readonly-users` no
 * campo. Para quem está na lista, o campo aparece DESABILITADO, com o valor; os
 * outros editam como sempre.
 *
 * A trava não depende do navegador: o MadBlade anota a regra no formulário da
 * tela (estado cifrado) e o Salvar a reavalia para o usuário LOGADO a cada
 * requisição — o que o navegador mandar para o campo travado é recusado, a
 * coluna de um registro existente fica com o valor do banco e o cadastro novo
 * fica com o valor que a tela deu (o "Valor padrão" da tag ou o do código).
 *
 * Regra (decisão do dono, 06/12/2026), a mesma do "Visível para"
 * ({@see VisibleFor::matches()}):
 *  - trava quem casa UM: o login em `readonly-users`, ou um dos grupos EFETIVOS
 *    (diretos + dos papéis e da unidade) em `readonly-groups`, pelo código;
 *  - o administrador dono (login `admin`, grupo 1) sempre edita;
 *  - sem sessão: trava. Listas vazias: não trava.
 * Nada aqui lança nem escreve nome de grupo ou usuário em mensagem.
 *
 * É restrição de TELA: o mesmo dado pode ser gravado por outra tela, pela
 * importação ou pela API — restrinja também lá.
 */
final class ReadonlyFor
{
    /**
     * O campo fica travado para o usuário da sessão?
     *
     * @param  list<string>|string  $groups
     * @param  list<string>|string  $users
     */
    public static function locks(array|string $groups, array|string $users): bool
    {
        $groups = is_array($groups) ? $groups : VisibleFor::parse($groups);
        $users  = is_array($users) ? $users : VisibleFor::parse($users);
        if ($groups === [] && $users === []) {
            return false;
        }

        $login = trim((string) VisibleFor::session('login'));
        $uid   = (int) VisibleFor::session('userid');
        if ($login === '' || $uid <= 0) {
            return true;
        }
        if (OwnerAdmin::session()) {
            return false;
        }

        return VisibleFor::matches($groups, $users, $login, $uid);
    }

    /**
     * Alguma das regras trava? (`[['g' => [...], 'u' => [...]], ...]`, como o
     * formulário guarda.) Lista que não é de regras = trava.
     */
    public static function locksAny(mixed $rules): bool
    {
        if (!is_array($rules)) {
            return true;
        }
        foreach ($rules as $rule) {
            if (!is_array($rule) || self::locks((array) ($rule['g'] ?? []), (array) ($rule['u'] ?? []))) {
                return true;
            }
        }

        return false;
    }
}
