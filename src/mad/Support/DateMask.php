<?php

namespace Mad\Support;

use Mad\I18n\MadLang;

/**
 * Máscara de data da TELA pelo idioma do app: inglês mostra mês/dia/ano,
 * português e espanhol dia/mês/ano. É o padrão de `<mad-date-field>` e
 * `<mad-datetime-field>` sem `display-mask`, e a gravação lê o texto com a
 * mesma máscara que o campo exibiu (MadFormRegistry::transformField) — antes
 * a gravação lia sempre dia/mês e um campo em mês/dia trocava os dois.
 */
final class DateMask
{
    /** Máscara de data da tela (ex.: `dd/mm/yyyy`, `mm/dd/yyyy`). */
    public static function date(?string $locale = null): string
    {
        return self::monthFirst($locale) ? 'mm/dd/yyyy' : 'dd/mm/yyyy';
    }

    /** Máscara de data e hora da tela (ex.: `dd/mm/yyyy hh:ii`). */
    public static function datetime(?string $locale = null): string
    {
        return self::date($locale) . ' hh:ii';
    }

    /**
     * Placeholder de um campo com a máscara (padrão: a de data do idioma):
     * `mm/dd/yyyy` em inglês, `dd/mm/aaaa` em português, `dd/mm/aaaa hh:mm`
     * com hora. Sai da própria máscara, então nunca diverge do que o campo lê.
     */
    public static function placeholder(?string $mask = null): string
    {
        $year = MadLang::t('mad.ui.year_letter');

        return strtr($mask ?? self::date(), [
            'ii' => 'mm',
            'y'  => $year === 'mad.ui.year_letter' ? 'y' : $year,
        ]);
    }

    /**
     * Só a parte da hora de uma máscara de data e hora: `dd/mm/yyyy hh:ii` →
     * `hh:ii`, com segundos → `hh:ii:ss`. Máscara sem hora → '' (fórum #631).
     */
    public static function timePart(string $mask): string
    {
        return preg_match('/[hH]{2}(?:.*(?:ii|MM|ss|SS))?/', $mask, $m) === 1 ? $m[0] : '';
    }

    /** O idioma escreve o mês antes do dia? (só o inglês, entre os do framework). */
    public static function monthFirst(?string $locale = null): bool
    {
        $locale = strtolower(str_replace('_', '-', $locale ?? MadLang::getLocale()));

        return explode('-', $locale)[0] === 'en';
    }

    /**
     * Máscara MAD → formato do `date()` do PHP. `mm` = mês e `ii`/`MM` =
     * minuto (convenção do seletor e do banco).
     */
    public static function toPhp(string $mask): string
    {
        return strtr($mask, [
            'yyyy' => 'Y', 'yy' => 'y',
            'mm' => 'm', 'MM' => 'i',
            'dd' => 'd',
            'hh' => 'H', 'HH' => 'H',
            'ii' => 'i',
            'ss' => 's', 'SS' => 's',
        ]);
    }
}
