<?php

namespace Mad\Grid;

use Illuminate\Database\Eloquent\Model;

/**
 * O estado que a abertura da tela de dentro pode trocar em propriedade estática e
 * em objeto do app, e que sobreviveria a ela (linha expansível, fórum #659): a
 * empresa atual guardada numa classe do app, os Models preparados.
 *
 * Tudo volta depois de cada linha. Na própria tela isso basta. Numa outra classe
 * do app, quem mudou pode ter trocado o que a pessoa vê: a página sai sem números.
 *
 * Não alcança: variável `static` dentro de função e objeto guardado dentro de
 * outro objeto.
 *
 * @internal
 */
final class RowCountState
{
    /**
     * Memória da plataforma no app gerado: valor lido do banco uma vez por
     * pedido, guardado pela chave dele (preferência, unidade). Não é troca de
     * contexto, e serve às outras linhas.
     */
    private const MEMORY = [
        \App\Service\Iam\AppConfigService::class,
        \App\Service\Iam\SecuritySettings::class,
        \App\Service\Iam\PasswordPolicyService::class,
        \App\Service\Iam\UnitLicenseService::class,
        \App\Service\Billing\BillingSettings::class,
        \App\Service\Sys\PreferenceService::class,
    ];

    /** Do Model do Laravel: o que ele lembra sobre a classe, igual em qualquer linha. */
    private const MODEL_MEMORY = [
        'mutatorCache', 'attributeMutatorCache', 'getAttributeMutatorCache', 'setAttributeMutatorCache', 'castTypeCache',
        'guardableColumns', 'classAttributes', 'isSoftDeletable', 'isPrunable', 'isMassPrunable', 'recursionCache',
    ];

    /** Classes já olhadas da lista do PHP (ela só cresce). */
    private int $seen = 0;

    /** @var list<\ReflectionProperty> estáticas das classes do app */
    private array $props = [];

    /** @var list<\ReflectionProperty> estáticas do Model do Laravel */
    private array $model = [];

    /** @var array<int, array{0: object, 1: object}> objeto do app => a cópia que a linha usa */
    private array $copies = [];

    public function __construct(private readonly string $screen)
    {
        foreach ((new \ReflectionClass(Model::class))->getProperties(\ReflectionProperty::IS_STATIC) as $prop) {
            if (!in_array($prop->getName(), self::MODEL_MEMORY, true)) {
                $this->model[] = $prop;
            }
        }
    }

    /**
     * Guarda o estado e devolve quem o põe de volta; ela responde a classe do app
     * que mudou, ou null.
     *
     * @return \Closure(): ?string
     */
    public function keep(): \Closure
    {
        $this->collect();
        $this->copies = [];

        // O Model usado pela primeira vez na contagem registrou os eventos dele no
        // app da tela, que é jogado fora: volta a "não preparado", com os escopos,
        // e se prepara de novo no app de verdade.
        $model = [];
        foreach ($this->model as $prop) {
            if ($prop->isInitialized()) {
                $model[] = [$prop, $prop->getValue()];
            }
        }

        // Copiar pode falhar (`__clone` do app): só depois das cópias algo muda.
        $kept = [];
        foreach ($this->props as $i => $prop) {
            if ($prop->isInitialized()) {
                $value    = $prop->getValue();
                $kept[$i] = [$value, $this->copy($value)];
            }
        }
        foreach ($kept as $i => [$value, $given]) {
            if ($given !== $value) {
                $this->props[$i]->setValue(null, $given);
            }
        }
        $known = count($this->props);

        return function () use ($model, $kept, $known): ?string {
            foreach ($model as [$prop, $value]) {
                $prop->setValue(null, $value);
            }
            $this->collect();
            $changed = null;
            foreach ($this->props as $i => $prop) {
                if (!$prop->isInitialized()) {
                    continue;
                }
                if (isset($kept[$i])) {
                    [$before, $given] = $kept[$i];
                } elseif ($i >= $known && $prop->hasDefaultValue()) {
                    $before = $given = $prop->getDefaultValue();   // classe carregada pela tela
                } else {
                    // Não tinha valor nenhum, e o PHP não deixa voltar a isso.
                    $changed ??= $prop->getDeclaringClass()->getName();
                    continue;
                }
                $same = $prop->getValue() === $given;
                if (!$same || $given !== $before) {
                    $prop->setValue(null, $before);
                }
                if (!$same && !is_a($this->screen, $prop->getDeclaringClass()->getName(), true)) {
                    $changed ??= $prop->getDeclaringClass()->getName();
                }
            }
            $this->copies = [];

            return $changed;
        };
    }

    /**
     * Os objetos do app que já estão no container, trocados por cópias.
     *
     * @param array<string, mixed> $instances
     * @return array<string, object>
     */
    public function copied(array $instances): array
    {
        $out = [];
        foreach ($instances as $name => $value) {
            $copy = is_object($value) ? $this->copy($value) : $value;
            if ($copy !== $value) {
                $out[$name] = $copy;
            }
        }

        return $out;
    }

    /** Objeto do app (solto ou numa lista) vira cópia; o resto volta como veio. */
    private function copy(mixed $value): mixed
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if (is_object($item) && ($copy = $this->copy($item)) !== $item) {
                    $value[$key] = $copy;
                }
            }

            return $value;
        }
        if (!is_object($value)) {
            return $value;
        }
        $id = spl_object_id($value);
        if (!isset($this->copies[$id])) {
            $ref  = new \ReflectionClass($value);
            $copy = !$ref->isInternal() && $ref->isCloneable()
                && !RowCountSource::isPackage($ref->getName(), (string) $ref->getFileName());
            $this->copies[$id] = [$value, $copy ? clone $value : $value];
        }

        return $this->copies[$id][1];
    }

    /** As estáticas das classes do app carregadas desde a última vez. */
    private function collect(): void
    {
        $classes    = get_declared_classes();
        $new        = array_slice($classes, $this->seen);
        $this->seen = count($classes);
        foreach ($new as $class) {
            $ref = new \ReflectionClass($class);
            if ($ref->isInternal() || in_array($ref->getName(), self::MEMORY, true)
                || RowCountSource::isPackage($ref->getName(), (string) $ref->getFileName())) {
                continue;
            }
            foreach ($ref->getProperties(\ReflectionProperty::IS_STATIC) as $prop) {
                if ($prop->getDeclaringClass()->getName() === $ref->getName() && !self::fromPackageTrait($ref, $prop->getName())) {
                    $this->props[] = $prop;
                }
            }
        }
    }

    /** Memória que uma trait do framework ou de um pacote guarda na classe que a usa. */
    private static function fromPackageTrait(\ReflectionClass $class, string $prop): bool
    {
        foreach ($class->getTraits() as $trait) {
            if ($trait->hasProperty($prop)) {
                return RowCountSource::isPackage($trait->getName(), (string) $trait->getFileName())
                    || self::fromPackageTrait($trait, $prop);
            }
        }

        return false;
    }
}
