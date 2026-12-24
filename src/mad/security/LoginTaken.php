<?php

namespace Mad\Security;

use Mad\Database\Concerns\AnswersAsFieldError;
use Mad\Form\MadValidationException;
use Mad\Http\MadResponse;
use Mad\Ui\MadToast;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * O cadastro de usuário não foi gravado: o login já é de outro cadastro.
 * Ver {@see UniqueLogin}.
 *
 * É uma MadValidationException: a tela que já trata a validação mostra o texto,
 * e a que não trata recebe o aviso do MadComponentHandler. Na API responde 422
 * com o erro em `login` ({@see AnswersAsFieldError}).
 */
final class LoginTaken extends MadValidationException implements HttpExceptionInterface
{
    use AnswersAsFieldError;

    public function __construct(string $text)
    {
        parent::__construct([$this->errorField() => $text], [$this->errorField()]);
        $this->message = $text;
    }

    public function errorField(): string
    {
        return 'login';
    }

    /** O texto vai inteiro no aviso: a tela pode não ter o campo `login`. */
    public function asInline(string $toast = self::DEFAULT_TOAST): MadResponse
    {
        return (new MadResponse())->merge(MadToast::warning($this->getMessage()));
    }

    public function getStatusCode(): int
    {
        return 422;
    }

    public function getHeaders(): array
    {
        return [];
    }
}
