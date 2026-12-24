<?php

namespace Mad\Security;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Reação do chat: um texto curto, sem caractere de marcação. Emoji simples,
 * composto, com tom de pele e bandeira valem, também os que o cliente pôs no
 * seletor dele. A regra é do pacote e se liga ao modelo do aplicativo:
 *
 *  - ao gravar, a que não vale é recusada;
 *  - ao ler, a que não vale não volta. O registro no banco não muda.
 *
 * Só escuta os eventos pelo nome do modelo: aplicativo sem chat não carrega nada.
 */
final class ChatReaction
{
    private const MODEL = 'App\\Models\\Comm\\ChatMessageReaction';

    private const COLUMN = 'emoji';

    private const MARKUP = ['<', '>', '"', "'", '&'];

    /** Em caracteres Unicode. O maior emoji composto tem 10; bandeira de país, 7. */
    private const MAX_LENGTH = 32;

    public static function listen(Dispatcher $events): void
    {
        $events->listen('eloquent.saving: ' . self::MODEL, [self::class, 'onSaving']);
        $events->listen('eloquent.booted: ' . self::MODEL, [self::class, 'onBooted']);
    }

    public static function valid(string $emoji): bool
    {
        return $emoji !== ''
            && mb_check_encoding($emoji, 'UTF-8')
            && mb_strlen($emoji, 'UTF-8') <= self::MAX_LENGTH
            && str_replace(self::MARKUP, '', $emoji) === $emoji;
    }

    public static function onSaving(Model $reaction): void
    {
        if (! self::valid((string) $reaction->getAttribute(self::COLUMN))) {
            throw new \InvalidArgumentException(mad_t('mad.form.option_invalid'));
        }
    }

    public static function onBooted(Model $reaction): void
    {
        $reaction::addGlobalScope('mad_chat_reaction', static function (Builder $query): void {
            foreach (self::MARKUP as $char) {
                $query->where($query->qualifyColumn(self::COLUMN), 'not like', '%' . $char . '%');
            }
        });
    }
}
