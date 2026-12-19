<?php
namespace Mad\Component;
use Mad\View\MadBlade;


/**
 * MadComponentWrapper — responsável por envolver um MadComponent em modal ou drawer.
 *
 * Extrai a lógica de _buildModal() e _buildDrawer() de MadComponent,
 * separando a responsabilidade de wrapping do ciclo de vida do componente.
 */
class MadComponentWrapper
{
    /**
     * Envolve o HTML do componente no wrapper configurado pela classe.
     * Retorna HTML pronto para enviar ao cliente.
     *
     * `$as` troca o wrapper da classe por este (a cortina do
     * `<mad-row-expand>` no modo cartão abre uma listagem, que é INTERNAL);
     * `$title` troca o título da classe, quando não vazio.
     */
    public static function wrap(MadComponent $component, string $html, ?string $as = null, string $title = ''): string
    {
        return match ($as ?? $component::getWrapper()) {
            MadComponent::MODAL  => self::buildModal($component, $html, $title),
            MadComponent::DRAWER => self::buildDrawer($component, $html, $title),
            default              => $html,
        };
    }

    private static function buildModal(MadComponent $component, string $html, string $title = ''): string
    {
        return MadBlade::render('_wrapper-modal', [
            'content' => $html,
            'id'      => $component->_getId(),
            'title'   => $title !== '' ? $title : $component::getTitle(),
            'icon'    => self::titleIcon($component),
            'size'    => $component::getSize(),
            'closeOnBackdrop' => $component::getCloseOnBackdrop(),
            'confirmClose'    => self::confirmDiscard($component),
            'draggable'       => self::staticFlag($component, 'draggable'),
            'position'        => self::modalPosition($component),
            'help'            => \Mad\Help\ManualRepository::headerButtonScreen($component),
            'back'            => self::returnTo($component),
        ]);
    }

    /**
     * Onde a janela da tela em modal abre (fórum #493). Opt-in na classe:
     *
     *     protected static string $modalPosition = 'top';
     *
     * `top`: centralizada na horizontal e colada no topo da tela. Qualquer
     * outro valor, ou a tela que não declara, abre no centro, como sempre.
     */
    private static function modalPosition(MadComponent $component): string
    {
        return strtolower(self::staticString($component, 'modalPosition')) === 'top' ? 'top' : 'center';
    }

    /**
     * Ícone antes do título da modal ou da cortina lateral que É a tela (fórum
     * #621). Opt-in na classe:
     *
     *     protected static string $titleIcon = 'heart-pulse';   // ou 'tabler:thinking'
     *
     * Mesmos nomes do `icon` do <mad-card>: Lucide em kebab-case ou Tabler com
     * o prefixo `tabler:`. Vazio, ausente ou fora desse formato: sem ícone,
     * como sempre. A página inteira não usa (o ícone dela é o do cabeçalho).
     */
    public static function titleIcon(MadComponent $component): string
    {
        $icon = self::staticString($component, 'titleIcon');

        return preg_match('/^(tabler:)?[a-z0-9]+(?:-[a-z0-9]+)*$/', $icon) ? $icon : '';
    }

    private static function buildDrawer(MadComponent $component, string $html, string $title = ''): string
    {
        return MadBlade::render('_wrapper-drawer', [
            'content' => $html,
            'id'      => $component->_getId(),
            'title'   => $title !== '' ? $title : $component::getTitle(),
            'icon'    => self::titleIcon($component),
            'size'    => $component::getSize(),
            'side'    => $component::getSide(),
            'closeOnBackdrop' => $component::getCloseOnBackdrop(),
            'confirmClose'    => self::confirmDiscard($component),
            'help'            => \Mad\Help\ManualRepository::headerButtonScreen($component),
            'back'            => self::returnTo($component),
        ]);
    }

    /**
     * Para onde volta a gaveta/modal que É a tela quando fecha sem trocar de
     * rota (fw#638): aberta pela URL — link de e-mail, favorito, F5, "Ir
     * para…" de uma trava — ela não tem tela por trás, e fechar no Salvar
     * (`closeDrawer()`), no X ou no Esc deixava a página vazia. O mad.js tenta
     * antes o voltar do histórico, quando a entrada anterior é do app; este é
     * o destino seguinte:
     *
     *   1. a tela declarada na classe (aceita `'Tela::metodo'`):
     *          protected static ?string $returnTo = 'ClienteList';
     *   2. por convenção, a listagem de onde o formulário herda a permissão
     *      (rota de resource) ou, pelo nome, `ClienteForm` → `ClienteList`,
     *      quando a classe existe;
     *   3. nenhuma (null): o mad.js vai para a tela inicial.
     *
     * Destino que a pessoa não pode abrir também cai na tela inicial.
     * Devolve `{class, method, url}` — a URL amigável assada aqui, como a do
     * `close="Tela"` do <mad-btn>.
     *
     * @return array{class:string, method:string, url:string}|null
     */
    private static function returnTo(MadComponent $component): ?array
    {
        try {
            $target = self::staticString($component, 'returnTo');
            if ($target === '') {
                $target = self::conventionalReturn($component);
            }
            if ($target === '') {
                return null;
            }
            [$class, $method] = array_pad(explode('::', $target, 2), 2, '');
            $class  = trim($class);
            $method = trim($method) !== '' ? trim($method) : 'show';
            if ($class === '' || !\Mad\Security\PermissionGate::canAccess($class)) {
                return null;
            }
            $url = '';
            try {
                $url = \Mad\Ui\MadAction::to($class, $method)->url();
            } catch (\Throwable) {
                $url = '';
            }

            return ['class' => $class, 'method' => $method, 'url' => $url];
        } catch (\Throwable) {
            return null;
        }
    }

    /** `XForm` → a listagem do resource (herança de permissão) ou `XList`, se existe; senão ''. */
    private static function conventionalReturn(MadComponent $component): string
    {
        $fqcn = get_class($component);
        $id   = \Mad\Registry\ControlRegistry::idFor($fqcn);
        $pos  = strrpos($id, '\\');
        $id   = $pos === false ? $id : substr($id, $pos + 1);

        $resourceList = \Mad\Routing\MadRoutes::resourceFormList($id);
        if ($resourceList !== null && $resourceList !== '' && $resourceList !== $id) {
            return $resourceList;
        }
        if (!str_ends_with($id, 'Form') || strlen($id) <= 4) {
            return '';
        }
        $list = substr($id, 0, -4) . 'List';
        $sibling = substr($fqcn, 0, -4) . 'List';
        if (str_ends_with($fqcn, 'Form') && class_exists($sibling) && is_subclass_of($sibling, MadComponent::class)) {
            return $list;
        }
        $resolved = \Mad\Registry\ControlRegistry::resolve($list);

        return ($resolved !== null && is_subclass_of($resolved, MadComponent::class)) ? $list : '';
    }

    /**
     * A tela pede confirmação antes de fechar com alteração não salva?
     * Opt-in na classe da tela:
     *
     *     protected static bool $confirmDiscard = true;
     *
     * Esc, X e clique fora perguntam antes de fechar a gaveta/modal; o
     * fechamento que vem do servidor (closeDrawer() depois de salvar), o
     * Voltar e o Cancelar fecham direto. Lido por reflexão: tela que não
     * declara a propriedade fecha como sempre.
     */
    private static function confirmDiscard(MadComponent $component): bool
    {
        return self::staticFlag($component, 'confirmDiscard');
    }

    /**
     * Interruptor opt-in declarado na classe da tela (`protected static bool
     * $<nome> = true;`). Lido por reflexão, sem declaração na base: uma tela
     * que já tem uma propriedade de instância com esse nome continua valendo
     * (redeclarar como estática daria erro fatal) e conta como desligado.
     *
     *   $confirmDiscard — pergunta antes de fechar com alteração não salva.
     *   $draggable      — modal da tela arrastável pelo cabeçalho (fórum #245).
     */
    private static function staticFlag(MadComponent $component, string $name): bool
    {
        try {
            $prop = new \ReflectionProperty($component, $name);
        } catch (\ReflectionException) {
            return false;
        }
        if (!$prop->isStatic()) {
            return false;
        }
        $prop->setAccessible(true);
        return filter_var($prop->getValue(), FILTER_VALIDATE_BOOL);
    }

    /**
     * Largura máxima da tela de página inteira (fórum #611). Opt-in na classe:
     *
     *     protected static string $maxWidth = '900px';   // ou '80%'
     *
     * O conteúdo da tela fica centralizado na área do sistema e não passa
     * dessa largura; numa área mais estreita (celular) ocupa a largura toda,
     * sem rolagem lateral. É o "Tamanho" das Propriedades da página quando o
     * Tipo de exibição é Página inteira — o `$size` continua sendo só a largura
     * da cortina lateral e da modal (as telas geradas sempre o declaram, por
     * isso a página inteira não o lê). Número puro vale px; aceita px, %, rem,
     * em e vw. Vazio, zero ou inválido: largura toda, como sempre.
     *
     * Devolve os atributos para a raiz `[mad-component]` (o `mad-ui.css`
     * aplica), ou '' quando não há limite.
     */
    public static function pageMaxWidthAttrs(MadComponent $component): string
    {
        $css = self::cssLength(self::staticString($component, 'maxWidth'));

        return $css === '' ? '' : ' data-mad-max-width style="--mad-max-width:' . $css . '"';
    }

    /** '900' → '900px'; '80%', '60rem', '70vw' passam; o resto → ''. */
    private static function cssLength(string $raw): string
    {
        if (!preg_match('/^(\d+(?:\.\d+)?)\s*(px|%|rem|em|vw)?$/i', trim($raw), $m) || (float) $m[1] <= 0) {
            return '';
        }

        $unit = isset($m[2]) && $m[2] !== '' ? strtolower($m[2]) : 'px';

        return $m[1] . $unit;
    }

    /**
     * Texto declarado na classe da tela (`protected static ?string $<nome> =
     * '...';`), lido por reflexão como o {@see staticFlag()}: sem declaração
     * na base. Ausente, de instância, null ou não-texto: ''.
     *
     *   $returnTo      — tela para onde a gaveta/modal aberta pela URL volta ao fechar (fw#638).
     *   $modalPosition — 'top': a modal da tela abre colada no topo (fórum #493).
     *   $maxWidth      — largura máxima da tela de página inteira (fórum #611).
     *   $titleIcon     — ícone antes do título da modal/cortina da tela (fórum #621).
     */
    private static function staticString(MadComponent $component, string $name): string
    {
        try {
            $prop = new \ReflectionProperty($component, $name);
        } catch (\ReflectionException) {
            return '';
        }
        if (!$prop->isStatic()) {
            return '';
        }
        $prop->setAccessible(true);
        $value = $prop->getValue();

        return is_string($value) ? trim($value) : '';
    }
}
