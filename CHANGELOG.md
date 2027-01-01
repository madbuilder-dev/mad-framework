# Novidades — Mad Framework

Mudanças do runtime dos apps gerados pelo MadBuilder, escritas para quem
constrói telas com as tags `<mad-*>`.

Formato baseado em [Keep a Changelog](https://keepachangelog.com/pt-BR/1.0.0/).
A partir do **5.0.0** (jul/2026): semver com fonte da verdade em
`packages/mad-framework/VERSION` — toda mudança em `packages/mad-framework/**`
bumpa a versão no mesmo commit (regra em `.claude/rules/framework-versioning.md`).
Uma entrada por versão, com até quatro seções — Novidades, Melhorias, Correções e
Atenção — e cada item em uma linha: `- **Área:** o que mudou para você.`
Detalhe técnico fica no commit e no PR; o histórico antigo, técnico, está
congelado em `docs/changelog-tecnico.md`.

## [5.438.1] — 2027-01-01

### Correções

- **Instalador:** quando o banco recusava uma ligação entre tabelas, a instalação parava com "Um dos itens escolhidos não existe mais. Atualize a tela e tente de novo.". Agora a tela diz a tabela, a coluna, o motivo (tipos diferentes ou registro que aponta para outro que não existe) e o que corrigir antes de instalar de novo.
- **Instalador:** instalação que termina com avisos agora mostra a lista na tela final, com o que fazer em cada um. Sem aviso, a tela é a mesma de antes.

## [5.438.0] — 2026-12-30

### Novidades

- **Listagem com ação em lote:** dá para dizer quais linhas podem ser marcadas (fórum #683). A tag `<mad-row-select>`, dentro da `<mad-grid>`, usa as mesmas condições das ações da linha, e você escolhe se a caixa da linha que não pode some ou fica desabilitada. Vale também para marcar a página, marcar todas do filtro, linhas agrupadas e cartões.
- **Ação em lote:** com essa condição, o servidor confere de novo quando a ação roda. Quem não atende mais fica de fora, a pessoa é avisada de quantos, e a ação não roda se não sobrar nenhum. Listagem sem a condição continua igual.

## [5.437.0] — 2026-12-25

### Correções

- **Segurança:** recomendamos atualizar; esta versão traz correções de segurança na montagem das telas.
- **Telas com tag no texto de uma propriedade:** um rótulo ou uma lista de Items com uma tag no meio do texto derrubava a tela inteira (fórum #332). Agora a tela abre e o texto aparece como foi escrito.
- **Propriedade com dois-pontos (`:label`, `:items`…):** as aspas duplas que o Studio grava quando o texto tem os dois tipos de aspa apareciam na tela como `&quot;`. Agora aparecem como aspas.
- **Documentos (GED):** abrir ou baixar o arquivo por um link público que venceu, pede senha ou não permite aquela ação mostrava uma página de erro em inglês. Agora aparece um aviso no idioma do sistema, dizendo o que fazer.

### Atenção

- **Tag dentro do valor de outra tag:** passa a ser texto, não componente. Para pôr um componente dentro de outro, use o corpo da tag ou um slot.

## [5.435.39] — 2026-12-25

### Melhorias

- **Meu perfil e Esqueci a senha:** ajustes no encerramento das outras sessões depois da troca da senha.

## [5.435.38] — 2026-12-25

### Correções

- **Filtros:** o campo da barra de filtros ligado a colunas como `user_id`, `created_by`, `tenant_id` ou `role` aparecia e não mudava a lista. Agora filtra na listagem, no quadro, no calendário e no dashboard. Para valer, salve a tela de novo no MadBuilder depois que esta mudança aparecer nas Novidades do Editor. Continuam como estão a tela que não for salva e as telas em que o código também usa a coluna, em que o campo já abre preenchido ou que servem de base para outra tela do projeto.

## [5.435.37] — 2026-12-25

### Correções

- **Preferências:** a opção mudada em Preferências (limites do login, regras e validade da senha, ações sem permissão) passa a valer na tarefa seguinte da fila, sem reiniciar o processo.

## [5.435.30] — 2026-12-25

### Correções

- **Tela de entrada:** a caixa de marcar agora fica ao lado do texto em "Trocar senha", em "Redefinir senha" e no aceite dos termos de uso. Antes, em alguns modelos, ela ficava acima.

## [5.435.28] — 2026-12-25

### Correções

- **Formulários:** o calendário de data, data e hora e período abria cortado, sem mostrar os dias, em formulário curto numa janela baixa, comum em notebook. Agora ele abre por cima da página e, se faltar altura, rola por dentro até os botões do fim.
- **Gaveta lateral:** em janela baixa, os botões do fim do calendário ficavam fora do alcance. Agora o calendário rola por dentro.

## [5.435.26] — 2026-12-25

### Correções

- **Meu perfil:** em app com SQLite de arquivo único, a senha troca também quando a conta está aberta em outro navegador ou aparelho. As outras sessões caem depois que a senha nova é gravada.
- **Meu perfil e Esqueci a senha:** se alguma sessão continuar aberta depois da troca, a tela avisa para sair da conta nos outros aparelhos.
- **Esqueci a senha:** depois de redefinir a senha pelo link, a pessoa entra de novo com a senha nova.

## [5.435.18] — 2026-12-25

### Melhorias

- **Documentos:** excluir uma pasta que tem permissão cadastrada, nela ou numa pasta acima, passa a levar as subpastas e os documentos dela para a pasta de cima, com as permissões da pasta excluída. Antes de excluir, a tela diz para onde vai o conteúdo e pergunta. Se alguém fosse ficar com um nível maior num documento, a pasta não é excluída, e a tela avisa. Sem permissão cadastrada, nada muda. Publique o projeto de novo para receber.

## [5.435.17] — 2026-12-25

### Correções

- **Painel:** o título e o subtítulo do cabeçalho aparecem como foram escritos, inclusive com sinais como `<` e `&`. Para usar negrito ou outra formatação, escreva o cabeçalho pronto em `panel-heading`: um `bph-left` com `bph-icon-circle` (o ícone), `bph-vsep` e `bph-text`; no `bph-text`, um `<span>` dentro de `bpage-header-subtitle` e o título em `bph-title`. Se o texto vier de uma variável, use `{{ }}`. Não use `panel-title`, `card-title` nem `data-bph-*`. Para receber a mudança, publique o projeto de novo.

## [5.435.15] — 2026-12-25

### Melhorias

- **Documentos:** quando há permissão cadastrada em pasta, a lista, a árvore de pastas, a busca e os contadores passam a mostrar a cada pessoa só o que ela pode abrir. Nenhum documento é apagado. Quem tem acesso a um documento dentro de uma pasta com permissão chega a ele pela árvore. Sem permissão cadastrada, nada muda. Publique o projeto de novo para receber.

## [5.435.12] — 2026-12-25

### Correções

- **Agente de IA dos aplicativos:** em alguns casos, uma gravação feita pelo agente depois de uma ferramenta falhar não ficava salva. Agora fica.

## [5.435.11] — 2026-12-25

### Correções

- **Agente de IA dos aplicativos:** os valores de `temperature` e `top_p` postos no código do agente voltam a valer para quem usa o Mad Coding Plan. O agente respondia, mas ignorava os dois.

## [5.434.131] — 2026-12-25

### Correções

- Correção de segurança; publique o projeto completo para recebê-la inteira.

## [5.434.130] — 2026-12-25

### Melhorias

- **Multi-unidade:** o texto do `UnitContext` traz o exemplo completo de como fixar a unidade no código e devolvê-la no fim, e de como ler todas as unidades numa consulta. O aviso do log de leitura sem unidade diz o mesmo.

### Correções

- **App gerado:** ajuste interno; nada muda nas telas. Chega pelo Atualizar framework.

## [5.434.65] — 2026-12-25

### Correções

- Correção de segurança; atualize todos os aplicativos.

## [5.434.63] — 2026-12-25

### Correções

- **Agente de IA dos aplicativos e MCP:** melhorias no tratamento de erros das ferramentas. Para investigar uma falha, consulte o registro do aplicativo.

## [5.434.25] — 2026-12-25

### Correções

- Correção de segurança; atualize todos os aplicativos. Uma página que já estava aberta pode precisar ser recarregada depois da atualização.

## [5.434.15] — 2026-12-25

### Correções

- Correção de segurança; atualize todos os aplicativos.
- **Mad Trace:** os campos de CPF, CNPJ e cartão aparecem mascarados no endereço e nos dados do pedido de cada evento novo.

## [5.434.14] — 2026-12-25

### Correções

- Correção de segurança; atualize todos os aplicativos.

## [5.434.13] — 2026-12-25

### Melhorias

- **Documentos:** os formulários de documento e de pasta seguem as permissões cadastradas. Onde há permissão cadastrada, o nível Editar permite editar documento, enviar versão nova e criar documento ou subpasta dentro da pasta; o nível Gerenciar permite mover documento e excluir, renomear ou mover pasta. Quem criou a pasta e o administrador podem excluí-la e renomeá-la; para movê-la, quem criou também precisa de Gerenciar. Só quem criou o documento, ou o administrador, pode levar para uma pasta com permissão um documento que não tem permissão cadastrada. No resto, sem permissão cadastrada, nada muda. Publique o projeto de novo para receber.

## [5.434.10] — 2026-12-25

### Correções

- **Documentos:** ajuste no registro de atividade do painel de detalhe. Quem abre ou baixa um documento a que tem acesso continua como antes.

### Atenção

- **Documentos:** essa tela faz parte do código do seu aplicativo. Para receber o ajuste, publique o projeto de novo; trocar só a versão do framework não basta.

## [5.434.9] — 2026-12-25

### Correções

- **Campo de busca:** quando o servidor recusa a busca, a lista aberta mostra o motivo. Antes ela dizia "Nenhum registro encontrado" e oferecia cadastrar.

## [5.434.5] — 2026-12-25

### Novidades

- **Senha:** ao trocar a senha, a tela oferece "Encerrar também os acessos MCP", com a quantidade de acessos ativos da conta. A opção vem desmarcada, e nada é encerrado sem marcar. Vale em Meu perfil, no link de "Esqueci a senha" e na troca pedida na entrada.

## [5.434.4] — 2026-12-25

### Correções

- Correção de segurança; atualize todos os aplicativos.

## [5.434.1] — 2026-12-25

### Correções

- **Checklist, ações por linha:** depois de um `reloadChecklist()`, a coluna montada com `transform` ou com `{campo}` ficava vazia, e as ações por linha sumiam da tela. Agora as linhas recarregadas mostram essas colunas como a tag as desenha, com os dados do registro aberto.
- **Checklist, ações por linha:** depois de abrir outro registro na mesma janela por uma ação, as ações por linha mostram e gravam as do registro aberto.
- **Checklist, ações por linha:** quando o `reloadChecklist()` acontece com o mesmo registro aberto, a ação de linha marcada e ainda não salva continua como a pessoa deixou.
- **Checklist, ações por linha:** o campo da sua tela que tem o mesmo nome de um campo da linha do checklist mantém o valor depois de um `reloadChecklist()`.

### Atenção

- **`reloadChecklist()`:** o `transform` da coluna passa a receber também as linhas que o seu código manda. Mande as linhas completas, com todos os campos que ele usa; se faltar algum e o `transform` der erro, a coluna fica vazia, como antes.
- **`saveChecklist()`:** na linha recarregada que aparece sem as caixas, fica o que estava gravado na coluna que o `$mapExtra` do `loadChecklist()` mostra. As outras colunas são as que o seu código grava. Desmarcar a linha continua tirando a ligação.
- **Tela com JavaScript seu dentro das linhas do checklist:** se ele monta caixas ou campos depois de uma recarga, o Salvar não sabe que eles voltaram e mantém o que estava gravado, mesmo que a pessoa desmarque. No `reloadChecklist()`, mande a linha completa, e o sistema desenha a caixa; ou ponha a caixa pela resposta de uma ação, com `->html()` na célula. Depois teste: desmarque a ação, salve e abra o registro de novo. Quem não tem JavaScript próprio nessas linhas não precisa fazer nada.

## [5.434.0] — 2026-12-25

### Correções

- **Grupos, Perfis e Programas:** correção no Salvar dessas três telas de administração. O jeito de usar não muda, e nenhuma configuração precisa ser refeita.

### Atenção

- **Grupos, Perfis e Programas:** essas telas fazem parte do código do seu aplicativo. Para receber a correção, publique o projeto de novo; trocar só a versão do framework não basta.

## [5.433.5] — 2026-12-25

### Correções

- **Anexos:** o arquivo antigo que tem acento gravado em outro formato no nome continua abrindo, baixando e podendo ser excluído.

## [5.433.4] — 2026-12-25

### Melhorias

- **Chat de IA:** pelo OpenRouter, os modelos que não são Claude continuam recebendo as instruções no formato de sempre com os pacotes novos do aplicativo.
- **Chat de IA:** quando o provedor de IA interrompe a resposta no meio, o chat mostra um aviso no idioma do aplicativo (português, inglês ou espanhol). O pedaço já recebido fica na tela.
- **MCP:** com os pacotes novos do aplicativo, os programas que se conectam ao endereço MCP continuam entrando como antes. O token continua obrigatório.
- **MCP:** a lista `allowed_origins` escrita no `config/mcp.php` do aplicativo passa a valer, com os pacotes novos.

### Correções

- **Consumo de IA:** quando a resposta do chat para no meio, os passos já concluídos entram no consumo e no limite de uso, com a situação `partial`.
- **Consumo de IA:** quando a pessoa fecha a página antes de a resposta do chat terminar, os passos já concluídos entram no consumo e no limite de uso. Antes, o pedido inteiro ficava com zero.
- **Consumo de IA:** quando o provedor recusa ou a conexão cai no meio de uma resposta do chat, os passos já concluídos entram no consumo e no limite de uso.

## [5.433.3] — 2026-12-25

### Novidades

- **App gerado:** dê um nome e uma cor ao ambiente e o app mostra uma faixa no topo e na tela de entrada, para ninguém testar no lugar errado. Escreva `MAD_ENVIRONMENT_NAME` (ex.: `Homologação`) e, se quiser, `MAD_ENVIRONMENT_COLOR` (`orange`, `yellow`, `green`, `blue`, `red` ou `gray`) no `.env` do servidor. Depois, rode `php artisan config:clear`. Sem nome, nada aparece.
- **App gerado:** o Teste Online mostra "Teste Online" e o Staging mostra "Staging" sozinhos.

### Atenção

- **App gerado:** o site público, a demonstração pública, as páginas sem login, a aprovação por link e o documento compartilhado não mostram a faixa. Não conte com ela nesses lugares.
- **CSS próprio:** com a faixa ligada, o app desce 28 px. Se você tem CSS com algo preso ao topo (`position: fixed; top: 0`) ou com altura de `100vh`, use `var(--mad-environment-height, 0px)`: por exemplo, `top: var(--mad-environment-height, 0px)` e `height: calc(100vh - var(--mad-environment-height, 0px))`. Sem a faixa, a variável vale zero.

## [5.433.2] — 2026-12-25

### Novidades

- **Listagem:** `<mad-bulk-action>` ganha `color`, a cor livre do botão no lugar da variante (`color="#7c3aed"`), como nas ações da linha. A confirmação do Excluir continua vermelha.
- **Formulário:** `<mad-btn>` ganha `bg`, a cor livre do botão. O `color` continua sendo a cor do ícone, e a `variant="danger"` continua deixando a confirmação vermelha.
- **Tema:** nos dois, o texto e o ícone saem claros ou escuros conforme a cor escolhida, iguais no tema claro e no escuro. Aceita `#hex`, `rgb()`, `hsl()` e nome de cor em inglês; valor que não é cor é ignorado.

### Melhorias

- **Formulário:** o `color` do `<mad-field-list-action>` passa a aceitar só cor, como nas ações da listagem: `#hex`, `rgb()`, `hsl()`, nome de cor em inglês ou `var(--token)`.

## [5.433.1] — 2026-12-25

### Novidades

- **Detalhe:** `confirm-close` no `<mad-detail-form>` com `mode="modal"` ou `mode="drawer"`: fechar a janela do item pelo X, Esc ou Cancelar, com algo digitado e ainda não adicionado, pergunta se a pessoa quer descartar ou continuar editando. Sem alteração, ou depois de Adicionar/Atualizar, fecha direto. Vem desligado (fórum #634).
- **Detalhe:** `draggable` no `<mad-detail-form mode="modal">`: a janela do item pode ser arrastada pelo cabeçalho, como no `<mad-modal>`. No celular ela continua fixa. Vem desligado (fórum #634).
- **Detalhe:** `cancel-outline` no `<mad-detail-form>` com `mode="modal"` ou `mode="drawer"`: o Cancelar da janela do item ganha borda e vai para a direita; o Adicionar/Atualizar continua à esquerda. Sem espaço para os dois, o Cancelar desce para a linha de baixo. Vem desligado (fórum #634).

### Correções

- **Detail Form:** em tela com confirmação ao fechar ou ao sair, adicionar, editar ou remover um item da lista não contava como alteração: o Esc fechava a tela sem perguntar e o item se perdia. Agora a tela pergunta. Adicionar e remover o mesmo item, atualizar sem mudar nada, ou só abrir um item e fechar, não pergunta.
- **Cortina lateral e modal:** com uma tela em modal ou cortina aberta por cima de outra, a cortina do item do Detail Form, ou qualquer `<mad-drawer>` da segunda tela, abria atrás dela, e o Esc não fechava nada. Agora ela abre na frente e o Esc fecha a janela de cima.
- **Cortina lateral e modal:** em tela com confirmação ao fechar, digitar um número e apertar Esc sem sair do campo, ou começar a edição pelo texto rico, fechava a tela sem perguntar e a mudança se perdia. Agora as duas contam como alteração.
- **Detail Form:** Radio, DB Radio e grupo de caixas de seleção, inclusive o do banco, marcados como obrigatórios deixavam adicionar o item sem escolha. Agora o Adicionar e o Atualizar não deixam passar o item vazio e mostram qual campo falta, como já faziam com texto e lista. Registro antigo com item sem a escolha continua abrindo e salvando; o aviso só aparece ao adicionar ou atualizar um item. Se o Radio tem uma opção de valor vazio, como "Nenhum", ela conta como escolha.
- **Listagem:** clicar em Baixar depois que a exportação expirou só mostrava falha no download, e abrir o endereço direto mostrava uma página de erro em inglês. Agora a tela avisa que o arquivo expirou e pede para gerar de novo, no idioma do sistema.
- **Detail Form:** com um `<mad-range-field>` entre os campos do item, a tela chamava o servidor sem parar, a janela do item se fechava sozinha e o que estava digitado sumia. Agora o Range funciona como os outros campos do item.

## [5.433.0] — 2026-12-25

### Novidades

- **Campos:** `<mad-datetime-field>` ganha `display-time-only`, que mostra só a hora (14:30) fora da edição. Ao clicar para editar aparecem a data e a hora, e o valor gravado não muda. Sem a opção, o campo fica como antes.

## [5.432.5] — 2026-12-24

### Correções

- **Botões que abrem outra tela:** quando o destino usa uma coluna com hífen, espaço ou acento no nome (`navigate="PedidoForm::onEdit({cod-pedido})"`), o registro certo volta a abrir. Na listagem ia o nome da coluna no lugar do valor, e no cadastro o botão só mostrava um aviso. Vale também para o quadro, o mapa, o menu da árvore e a lista de itens.

## [5.432.4] — 2026-12-24

### Correções

- **Botão que abre em cortina:** ajuste.

## [5.432.3] — 2026-12-24

### Novidades

- **Campos:** `force-case="sentence"` deixa só a primeira letra do texto em maiúscula e o resto em minúscula, enquanto a pessoa digita. Vale no campo Texto, inclusive dentro do Detail Form, na coluna de texto do Field List e na coluna da planilha. As outras opções não mudam.

### Atenção

- **Campos:** com `force-case="sentence"`, siglas e nomes no meio do texto também ficam em minúsculas: "Exame do SUS" vira "Exame do sus".

## [5.432.2] — 2026-12-24

### Novidades

- **Card:** o Enter no Rodapé vira quebra de linha na tela, também no texto que vem do banco ou de uma tradução. O texto continua sendo só texto: tag HTML aparece escrita.

### Atenção

- **Card:** o rodapé que já tem quebra no meio do texto aparecia numa linha só e passa a aparecer em várias depois de publicar o app. Isso vale para o Enter que alguém já digitou no Rodapé, para o texto do código partido em linhas sem espaço no começo e para o texto que vem do banco ou de uma tradução.
- **Card:** no texto escrito direto no Rodapé, a linha que começa com espaço continua junto da anterior. No texto que vem do banco ou de uma tradução, toda quebra vira linha.

## [5.432.1] — 2026-12-24

### Novidades

- **Listagens:** a linha expansível (`<mad-row-expand>`) ganha `show-count`, que mostra ao lado da seta quantos registros há dentro de cada linha. Vem desligado; sem ele, a listagem fica como antes. Vale também nos cartões.
- **Listagens:** sem registros, a seta fica apagada, mas continua abrindo, para cadastrar o primeiro por ali. Ao incluir ou excluir dentro da linha, só o número dela muda.
- **Listagens:** o número só aparece quando é certo que bate com o que a tela de dentro mostra. Se ela busca dados no banco ao abrir, como o nome do cliente para o título, mande o dado pronto: `:params="['cliente_id' => '{id}', 'cliente_nome' => '{nome}']"`.
- **Listagens:** a quantidade aparece em páginas de até 200 linhas. Quando a contagem demora, a página abre sem o número.

## [5.432.0] — 2026-12-24

### Novidades

- **Acesso MCP:** em Meu perfil, aba Acesso MCP, você escolhe a validade do token (1, 30, 90 ou 365 dias) e vê quando cada um vence.

## [5.431.29] — 2026-12-24

### Correções

- **Botão:** o link do WhatsApp com `{campo}` abre a conversa certa também quando o campo tem máscara de celular. O número vai só com dígitos, e a mensagem continua como foi escrita. Vale também para o item de menu, o callout e o menu de contexto da árvore.

## [5.431.28] — 2026-12-24

### Correções

- Correção de segurança; atualize todos os aplicativos.

## [5.431.27] — 2026-12-24

### Correções

- Campo de busca, botão Adicionar do Detail Form e botão Copiar: textos com apóstrofo ou & aparecem e são copiados do jeito certo.

## [5.431.26] — 2026-12-24

### Correções

- Correção de segurança; atualize todos os aplicativos.

## [5.431.21] — 2026-12-24

### Correções

- **Detail Form e Lista de itens:** numa tabela sem coluna de chave, o Salvar não apaga mais itens que a tela não mostrou. Se outra pessoa mudou os itens enquanto a tela estava aberta, a lista não é gravada e aparece um aviso para recarregar.
- **Detail Form e Lista de itens:** quando as linhas não são gravadas, a tela mostra o aviso e deixa de mostrar junto a mensagem padrão de registro salvo. Mensagem escrita por você continua aparecendo.

## [5.431.15] — 2026-12-24

### Correções

- Correção de segurança; atualize todos os aplicativos.
- O cadastro de usuário recusa um login que já existe.

## [5.431.14] — 2026-12-24

### Correções

- Correção de segurança; atualize todos os aplicativos.

## [5.431.13] — 2026-12-24

### Correções

- Correção de segurança; atualize todos os aplicativos.

## [5.431.12] — 2026-12-24

### Correções

- Correção de segurança; atualize todos os aplicativos.

## [5.431.11] — 2026-12-24

### Correções

- Correção de segurança; atualize todos os aplicativos.

### Atenção

- **Lista de itens, coluna Arquivos guardada no banco:** as telas não precisam de mudança. Se o seu código monta à mão o endereço de baixar esses arquivos, use `mad_blob_url('Modelo', $id, 'coluna', 'nome.pdf')`. A troca pode ser feita antes de atualizar. Depois da atualização, esse endereço vale por algumas horas: se o seu código o guarda ou envia por e-mail, use o link da tela no lugar.

## [5.431.10] — 2026-12-24

### Correções

- Correção de segurança; atualize todos os aplicativos.

## [5.431.9] — 2026-12-24

### Melhorias

- **Upload Múltiplo:** tirar um anexo agora vale também quando a pessoa salva por um botão com ação própria (`mad:click`), em formulário que tem envio (`submit`). Não é mais preciso ter um botão de envio na tela.
- **Upload Múltiplo:** o número máximo de arquivos agora conta os que já estão gravados também no botão com ação própria.

### Correções

- **Upload Múltiplo:** em telas que gravam dois cadastros no mesmo Salvar, um arquivo novo podia aparecer repetido na lista de anexos. Agora ele é gravado uma vez só.
- **Upload Múltiplo:** salvar com a tela carregada pela metade, por falha na rede, podia apagar os anexos do registro. Agora os anexos ficam.

### Atenção

- **Upload Múltiplo:** publique de novo cada aplicativo e peça para as pessoas recarregarem as telas abertas. Numa página aberta antes, o botão com ação própria continua sem tirar anexos.

## [5.431.7] — 2026-12-24

### Correções

- **Upload:** depois de duplicar um cadastro, trocar ou remover um arquivo na cópia mantém o arquivo do original.
- **Upload:** com `file-name="original"` ou `"record"`, se já existe um arquivo com o mesmo nome na pasta, o novo é gravado com outro nome. Trocar o arquivo do próprio registro mantém o nome. Se outro sistema lê esses arquivos pelo nome, use o caminho gravado no registro.

## [5.431.4] — 2026-12-24

### Correções

- Correção de segurança; atualize todos os aplicativos.

## [5.431.3] — 2026-12-24

### Correções

- **Upload Múltiplo:** salvar o formulário podia apagar anexos que ninguém tirou. Acontecia em três casos: na tela em que o formulário tem botão de envio e outro botão com ação própria (`mad:click`) também salva; com o formulário em leitura, quando um botão da tela salva, como Aprovar; e depois que uma ação abria outro registro na mesma tela. Agora só sai o anexo que a pessoa tirou.
- **Upload Múltiplo:** tirar um anexo não apaga mais o arquivo que outro registro da mesma tabela também usa, como depois de duplicar.
- **Lista de itens:** o mesmo acontecia com os arquivos da coluna do tipo Arquivos. Agora só sai o arquivo que a pessoa tirou da linha.
- **Botão de anexo:** depois que uma ação abria outro registro na mesma tela, o arquivo já gravado no registro anterior podia ser gravado também no que foi aberto. Agora o Salvar avisa e não grava o mesmo arquivo nos dois.

### Atenção

- **Anexos:** atualize o framework do projeto, publique de novo cada aplicativo e peça para as pessoas recarregarem as telas abertas. Numa página aberta antes da atualização, tirar um anexo só vale depois de recarregar. A atualização não recupera o que já foi apagado: confira os registros e, se preciso, anexe outra vez.
- **Upload Múltiplo:** se o formulário tem envio (`submit`), tire anexos salvando pelo botão de envio. Pelo botão com ação própria os anexos novos são gravados, mas o anexo que já estava gravado continua, mesmo tirado da tela, e nenhum aviso aparece. O aviso só aparece quando a pessoa tira um arquivo que ela acabou de gravar naquela mesma página. Formulário sem `submit` não muda: tirar anexo funciona no botão com ação própria.
- **Upload Múltiplo:** se o formulário tem `submit` mas a tela não mostra nenhum botão de envio, por enquanto não dá para tirar anexos nela. Até a próxima versão, ponha um botão de envio no formulário.
- **Upload Múltiplo:** se a tela ainda mostra os anexos de outro registro e a pessoa põe ou tira algum, o Salvar avisa e o formulário não é gravado. Basta fechar a tela e abrir o registro de novo. Em tela que preenche o formulário com `fill([...])`, o Salvar pode não perceber a troca: na ação que abre o outro registro, use `fill($registro)`, com o próprio registro, e chame `$this->forceFullRender()`.

## [5.431.0] — 2026-12-24

### Melhorias

- **Layout:** nas abas verticais, `list-width` define a largura da coluna das abas em px, de 120 a 480: `<mad-tabs variant="vertical" list-width="300">`. Sem ele, a coluna continua com 220 px. No celular nada muda.

### Correções

- **Layout:** Abas dentro de outras abas passam a mostrar a variante escolhida em cada grupo. Quem tinha abas em linha dentro de abas verticais vai vê-las em linha depois de atualizar o framework.
- **Upload:** a imagem mostrada depois de salvar é a nova.

## [5.430.13] — 2026-12-24

### Correções

- **Botão de anexo:** correção ao salvar mais de uma vez na mesma tela.

## [5.430.12] — 2026-12-24

### Correções

- Correção de segurança; atualize todos os aplicativos.

## [5.430.11] — 2026-12-24

### Melhorias

- **Listagem (grid):** numa tela com formulário e listagem, salvar uma cortina ou janela aberta por cima agora mantém a listagem na página, na busca e nas colunas em que estava. Antes ela voltava para a primeira página.
- **Detail Form / Lista de itens:** ao editar um registro relacionado pela cortina ou janela, o nome dele nas linhas da lista agora atualiza, sem mexer nos itens ainda não salvos.

### Correções

- **Combo de banco (`<mad-dbcombo-field>`):** numa tela com listagem ou Detail Form, salvar o cadastro aberto pelo lápis trazia de volta o valor antigo nos campos de `<fill>`. Agora eles ficam com o valor novo, com ou sem lista na tela (fórum #519).
- **Formulário:** com listagem ou Detail Form na tela, salvar uma cortina ou janela aberta por cima apagava o que ainda não estava salvo: texto digitado enquanto a tela atualizava, arquivo escolhido e item meio preenchido. Agora tudo isso fica (fórum #519).
- **Listagem (grid):** com uma listagem embutida por `<mad-transporter>` e filtrada por um campo do formulário, salvar o cadastro aberto por ela, numa tela de página inteira, fazia a listagem perder o filtro e mostrar todos os registros. Agora o filtro fica (fórum #591).

### Atenção

- **Formulário com lista:** ao salvar uma cortina ou janela, a tela de trás que tem formulário atualiza só a lista. Texto calculado, contador, bloco `@if` e opções de combo fora da lista deixam de ser refeitos sozinhos. Para atualizar um deles, dê um `id` ao trecho e acrescente `->html('#total', $total)` ao retorno do salvar da cortina. Tela só de listagem continua atualizando inteira.
- **Filtro da listagem:** filtro escrito na tela com ação de outro nome (como `submit="filtrar"`) conta como formulário: a listagem atualiza, e os indicadores em volta não. Use `submit="onReload"` ou o `->html()` acima.

## [5.430.10] — 2026-12-23

### Melhorias

- **Autenticação:** login com Google ou Microsoft mais seguro. Na primeira entrada, a conta que já tem senha pede essa senha uma vez, para ligar as duas formas de entrar.
- **Autenticação:** quem não souber a senha escolhe "Não sei a senha" e segue pela tela.

### Atenção

- **Autenticação:** a atualização cria três colunas na tabela de usuários. Se o banco não permitir, rode a migração com um usuário que possa criar colunas.

## [5.430.9] — 2026-12-23

### Correções

- **Checklist e DB Checklist:** numa tela em que um botão ou uma ação sua abre um registro na mesma janela, o checklist podia mostrar as marcas do registro anterior, e o Salvar gravava essas marcas no registro aberto. Agora a janela mostra as marcas do registro aberto, e salvar sem mexer não muda nenhuma. Vale para `setItems()`, `reloadChecklist()`, `fill()` e `set()`, sem alterar a tela.
- **DB Checklist com `mode="table"`:** o mesmo acontecia quando a ação redesenhava a tela com `forceFullRender()`. Agora aparecem as marcas do registro aberto, e o que você marcou e ainda não salvou continua lá enquanto o registro for o mesmo.
- **Checklist:** com duas telas abertas e um checklist de mesmo nome nas duas, a ação de uma podia trocar a lista da outra. Agora troca só a da própria tela.
- **Checklist:** a coluna montada com `transform` ou com `{campo}` ficava vazia depois de um `setItems()`. Agora continua preenchida.
- **Grupo de caixas (`<mad-checkbox-group-field>` e `<mad-dbcheckbox-group-field>`):** numa tela em que um botão ou uma ação sua abre outro registro na mesma janela, o campo podia continuar com a seleção do registro anterior. Agora mostra a do registro aberto, e salvar sem mexer não muda nada. Vale para `setItems()`, `fill()` e `set()`, sem alterar a tela.
- **Entrada múltipla (`<mad-multi-entry-field>`):** a mesma correção.
- **Seleção com caixas (`<mad-select-check-field>` e `<mad-dbselect-check-field>`):** a mesma correção.
- **Multi busca (`<mad-multi-search-field>` e `<mad-dbmulti-search-field>`):** a mesma correção.
- **Lista ordenável (`<mad-sort-list-field>`):** a mesma correção, com a ordem do registro aberto.
- **Grupo de caixas, Entrada múltipla e Lista ordenável:** com duas telas abertas e um campo de mesmo nome nas duas, a ação de uma podia trocar a lista da outra. Agora troca só a da própria tela.
- **Lista ordenável do banco (`<mad-dbsort-list-field>`):** ao editar, a lista abria sempre na ordem padrão, e salvar sem mexer trocava a ordem gravada por essa. Agora abre na ordem gravada no registro, e salvar sem mexer a mantém. Item que não existe mais sai da lista, item novo entra no fim, e registro sem ordem gravada abre na ordem padrão, como antes. A tela que passa a ordem em `:selected` continua igual.
- **Lista ordenável do banco:** numa tela em que um botão ou uma ação sua abre outro registro na mesma janela, a lista também passa a acompanhar o registro aberto.

### Atenção

- **Checklist e DB Checklist:** se você tem uma tela que abre o registro e recarrega um checklist por código de ação, abra os registros salvos por ela e confira as marcas: as que ficaram trocadas antes desta versão não voltam sozinhas. O cadastro gerado pelo Studio, aberto pela listagem, não tinha esse problema.
- **`reloadChecklist()`:** sem informar as marcas, a lista troca e as marcas da tela ficam como estão; se a ação abriu outro registro, nenhuma fica marcada. Para deixar sem marca, passe `[]`.
- **`setItems()`:** sem informar as marcas, continua marcado o item de mesma chave que a pessoa já tinha marcado. Se na sua tela a mesma chave passa a ser outro item (por exemplo, a posição da linha de um arquivo), passe as marcas novas no terceiro parâmetro, ou `[]` para a lista chegar sem nenhuma.
- **Lista ordenável do banco:** a ordem perdida antes desta versão não volta sozinha. Abra o registro, ordene de novo e salve.

## [5.430.8] — 2026-12-22

### Correções

- Correção de segurança; atualize todos os aplicativos.

## [5.430.7] — 2026-12-22

### Correções

- **Segurança:** recomendamos atualizar; esta versão traz correções de segurança.
- **Etapas (`<mad-db-steps>`):** o nome da etapa que vem do banco aparece como foi gravado, como texto.

## [5.430.6] — 2026-12-22

### Correções

- **Segurança:** recomendamos atualizar; esta versão traz correções de segurança.

### Melhorias

- **Dica (`title`):** negrito, itálico, quebra de linha e lista escritos na própria dica valem também com dado no meio, por exemplo `title="Cliente: <b>{{ $nome }}</b><br>Contrato ativo"` ou `title="<ul><li>Pago</li><li>Entregue</li></ul>"`. A dica que chega pronta numa variável aparece como texto: se ela tinha formatação, escreva a formatação direto no `title`.

## [5.430.5] — 2026-12-22

### Correções

- **Detail Form:** a opção escolhida num Radio (`<mad-radio-field>` ou `<mad-dbradio-field>`) dentro do item não era gravada. O item novo ficava sem a escolha, ou com a opção padrão, e trocar a opção de um item existente mantinha a antiga. Agora grava a opção escolhida.
- **Detail Form:** ao editar um item, o Radio mostrava a escolha de outro item ou nenhuma. Agora mostra a que está gravada, e o item novo abre limpo ou com a opção padrão.
- **Detail Form:** com um Radio de mesmo nome no formulário principal ou em outro Detail Form da tela, escolher a opção do item mudava a de lá. Agora cada um guarda a sua.

### Atenção

- **Detail Form:** para receber a correção, atualize o framework do projeto. Itens gravados antes podem estar sem a escolha do Radio, ou com a opção padrão no lugar dela. A atualização não recupera essas escolhas: confira os itens e marque de novo.

## [5.430.4] — 2026-12-22

### Correções

- **Segurança:** Correção de segurança; atualize todos os aplicativos. Inclui as da 5.430.1, da 5.430.2 e da 5.430.3.
- **Lista de itens (`<mad-field-list>`):** uma opção de lista ou de rádio com apóstrofo no valor não aparecia marcada na linha. Agora aparece, como as outras.
- **Campo de faixa (`<mad-range-field>`):** um valor que não é número quebrava o campo. Agora o campo abre no padrão (50). Um sufixo com apóstrofo também aparece inteiro.
- **Campo de cor (`<mad-color-field>`) e coluna de cor editável da listagem:** a amostra ao lado do campo mostra a cor gravada. Um valor que não é cor continua no campo, a amostra fica vazia e o seletor abre no preto.

## [5.430.3] — 2026-12-22

### Correções

- **Segurança:** Correção de segurança; atualize todos os aplicativos. Inclui as da 5.430.1 e da 5.430.2.
- **Árvore (`<mad-tree-view>`):** nomes com acento e sinais aparecem e chegam às ações do menu de botão direito como foram gravados.
- **Árvore (`<mad-tree-view>`):** a opção do menu de botão direito que abre outra tela com o item (`navigate="Tela::metodo({id})"`) passou a funcionar também quando o id é texto, como UUID ou um código com `&` ou `#`.

### Melhorias

- **Árvore (`<mad-tree-view>`):** no menu de botão direito de um item incluído depois pela tela, os campos do item (`{campo}`) agora são preenchidos como nos outros itens. Antes, só `{id}`, `{name}` e `{label}`.

## [5.430.2] — 2026-12-22

### Correções

- **Segurança:** Correção de segurança; atualize todos os aplicativos. Inclui as da 5.430.1.
- **Textos das propriedades das telas:** aparecem como foram digitados, inclusive com aspas, barras e quebra de linha. Antes, alguns derrubavam a tela.
- **Botão:** abrir ou fechar gaveta e modal (`open-drawer`, `open-modal`) com aspa ou barra no nome quebrava o clique. Agora o nome vai inteiro.
- **Detail Form:** um nome com espaço ou hífen derrubava a tela. Agora a tela abre e a lista começa vazia.
- **Documento (PDF):** o texto de "sem itens" do repetidor, como `empty="Nenhum item"`, derrubava o documento. Agora aparece como texto.

### Atenção

- **Textos das propriedades das telas:** duas barras seguidas (`\\`) num texto agora aparecem como duas. Antes viravam uma só.
- **Documento (PDF):** `empty` sem `:` no repetidor passa a ser sempre texto. Para HTML ou expressão, use `:empty`.

## [5.430.1] — 2026-12-21

### Correções

- Correção de segurança; atualize todos os aplicativos.

## [5.430.0] — 2026-12-21

### Novidades

- **Autenticação:** com a sessão vencida, um clique num botão da tela aberta (Salvar, Buscar) levava direto ao login, sem aviso. Agora aparece "Sessão expirada", e "Entrar novamente" leva ao login e de volta à mesma tela.
- **Autenticação:** a ação clicada com a sessão vencida continua sem rodar, e nada é gravado: entre de novo e repita. Abrir uma tela pelo menu ou pelo endereço segue como antes.

## [5.429.3] — 2026-12-21

### Correções

- **Combo de banco (`<mad-dbcombo-field>`):** o lápis de `allow-edit` aparecia com o combo vazio e não fazia nada ao clicar. Agora só aparece com um registro escolhido e some quando o combo fica vazio (fórum #519).
- **Combo de banco (`<mad-dbcombo-field>`):** ao salvar o cadastro aberto pelo lápis, o aviso dizia "Registro cadastrado e selecionado.". Agora diz "Registro atualizado."; o `create` (+) continua com o aviso de cadastro (fórum #519).
- **Combo de banco (`<mad-dbcombo-field>`):** depois de salvar o cadastro aberto pelo lápis, os combos que dependem dele (`depends-on`), e os que dependem desses, voltavam para "Selecione...". Agora continuam com o que estava escolhido, e os campos de `<fill>` atualizam com o registro salvo. Trocar o combo para outro registro continua limpando os dependentes (fórum #519).
- **Combo de banco (`<mad-dbcombo-field>`):** com `lazy-options` (carregar só ao buscar), o lápis de `allow-edit` não aparecia ao escolher um registro pela busca, e no registro que já vinha escolhido o clique não abria o cadastro. Agora o lápis acompanha a escolha e abre o registro escolhido (fórum #519).

## [5.429.2] — 2026-12-21

### Correções

- **Formulário:** o botão que abre outra tela passando uma coluna do registro, como `navigate="PessoaForm::onEdit({cliente_id})"` (o que **Navegação › Argumentos › Coluna** grava), dava erro 500 e o formulário não abria. Agora abre o registro dessa coluna, também nas telas já gravadas. Em cadastro ainda não salvo, o botão só avisa que é preciso salvar antes.
- **Formulário:** argumento de navegação mal escrito num botão, como um Literal com parêntese faltando, não derruba mais a tela inteira: o formulário abre e o botão avisa no clique que os Argumentos precisam ser conferidos.

## [5.429.1] — 2026-12-20

### Melhorias

- **Detail Form / Lista de itens:** numa Consulta (tela que só mostra o registro), a lista agora avisa no topo que não é gravada: as linhas já salvas não aparecem ali e o que for lançado se perde. Para lançar itens, monte a lista num Formulário. Em Formulário nada muda.

### Correções

- **Listagem:** a ação da linha que abre outra tela passando uma coluna, como `navigate="PessoaForm::onEdit({pessoa_id})"` (o que **Navigate › Argumentos › Coluna** e o modo Manual gravam), dava erro 500 ao abrir. Agora abre o registro dessa coluna, também nas telas já gravadas. Ações com `{id}` e com **Parâmetros** continuam iguais.

## [5.429.0] — 2026-12-19

### Novidades

- **Formulário:** o **Detail Form** ganha **Carregar só ao buscar**. Ligado, a lista de marcação abre vazia, com a caixa de busca, e só traz do servidor as opções que batem com o que foi digitado. Os itens já marcados continuam aparecendo e destacados. Desligado, a lista segue como antes.

## [5.428.0] — 2026-12-19

### Novidades

- **Layout:** a tela que abre em modal ou na cortina lateral pode mostrar um ícone antes do título, com `protected static string $titleIcon = 'heart-pulse';` (Lucide ou `tabler:`). Sem a declaração, o título fica como sempre.
- **Layout:** `<mad-modal>` ganha `icon`, como o `<mad-drawer>` já tinha.

## [5.427.2] — 2026-12-19

### Correções

- **Formulário:** o botão "Duplicar" pronto (`<mad-btn duplicate model="…">`) mostrava "Salve o registro antes de duplicar." num registro já salvo e não abria a cópia. Agora abre a cópia no próprio formulário, sem gravar até o Salvar.

## [5.427.1] — 2026-12-19

### Correções

- **Formulário:** o botão "Duplicar" pronto (`<mad-btn duplicate model="…">`) dava "Método não permitido" em tela comum. Agora copia o registro aberto e abre a cópia no próprio formulário, sem gravar até o Salvar.

## [5.427.0] — 2026-12-19

### Novidades

- **Layout:** o `<mad-card>` ganha `title-color` e `icon-color` para mudar a cor do título e do ícone do cabeçalho, só naquele card. A cor vale nos temas claro e escuro; sem elas, nada muda.

## [5.426.0] — 2026-12-19

### Novidades

- **Listagem:** "Duplicar" pronto na linha (`+ Ação`): copia o registro da linha com as mesmas opções do "Duplicar selecionados" (campo marcado como cópia, campos que zeram, itens que vão junto). Sem código.
- **Formulário:** botão "Duplicar" pronto (`<mad-btn duplicate model="…">`): copia o registro aberto e abre a cópia preenchida no próprio formulário. Nada grava até o Salvar.

### Atenção

- As ações novas só aparecem onde o app as declara. Apps que não usam "Duplicar" não mudam.

## [5.425.0] — 2026-12-19

### Novidades

- **Layout:** tela em página inteira pode ter largura máxima com `protected static string $maxWidth = '600px';` (px ou %). O conteúdo fica centralizado na área do sistema e, numa tela mais estreita, como no celular, ocupa a largura toda. Sem ela, nada muda.

## [5.424.3] — 2026-12-19

### Correções

- **Detalhe:** "Campos do detalhe" (`<mad-detail-fields>`) fora de um Detail Form derrubava a tela inteira com "View [components.detail-fields] not found". Agora a tela abre e mostra o conteúdo; com APP_DEBUG, um aviso aponta o container fora do lugar.

## [5.424.2] — 2026-12-19

### Melhorias

- **Layout:** nas abas verticais, o conteúdo da aba agora ocupa toda a largura ao lado da lista de abas, como nas horizontais. Antes parava em 640 px e um editor de texto ficava na metade da área. No celular, com as abas empilhadas, o conteúdo usa a largura toda.

## [5.424.1] — 2026-12-18

### Correções

- **Detalhe:** com mais de um detalhe na mesma tela (um em cada aba, por exemplo), o "Permitir marcar vários" do segundo em diante mostrava "Nenhuma opção para marcar" com o combo à vista. Agora cada detalhe lista as opções do próprio campo.
- **Detalhe:** a condição "Visível quando" de uma coluna valia também para a coluna de mesma posição de outro detalhe da tela. Agora cada detalhe usa as próprias condições.

## [5.424.0] — 2026-12-18

### Novidades

- **Layout:** **Uma aba por vez** (antes "Modo de aba única", em Preferências › Navegação) agora também pode vir ligada do MadBuilder, em Contas e permissões. Vem desligada; quem já tinha ligado no app continua com ela.

### Correções

- **Autenticação:** "Sessão única por usuário", ligada nas Propriedades do projeto no MadBuilder, agora vale no app: entrar com a mesma conta em outro navegador encerra a sessão anterior, que volta ao login na próxima ação. As sessões de outros usuários continuam. Antes a opção não chegava ao app.
- **Layout:** com duas abas do sistema abertas no mesmo navegador, entrar com outro usuário ou sair numa delas agora avisa na outra, que pede para recarregar. Antes ela seguia mostrando o usuário anterior no topo.
- **Layout:** em **Uma aba por vez**, o aviso da 2ª aba aparece num cartão no centro, nas cores do tema, sem apagar a página. Fechando a 1ª aba, a 2ª oferece **Usar esta aba**; antes ficava parada até recarregar.
- **Autenticação:** "Usuário pode se auto cadastrar" e "Usuário pode resetar a sua senha", das Propriedades do projeto no MadBuilder, agora valem no app: os links **Criar conta** e **Redefinir senha** do login seguem a opção. O MadBuilder ajustou a opção de cada projeto ao que o app já fazia: publicar não muda nada até você trocá-la.
- **App gerado:** essas mudanças, inclusive a do login logo abaixo, ficam no app, que o Atualizar framework não altera: app já publicado recebe publicando o projeto de novo, ou pela Central de Comando › **Código Fonte** e depois publicando, para as opções do MadBuilder chegarem.

### Atenção

- **Autenticação:** mudança de comportamento no login. Com alguém já conectado no navegador, entrar com outro usuário é recusado com "Já existe um usuário conectado neste navegador", com **Sair** e **Voltar ao sistema**; para trocar de usuário, saia antes. O mesmo usuário só volta ao sistema. O cadastro pelo site também não cria a conta nova enquanto houver alguém conectado. Vale em todos os apps, sem opção para desligar.

## [5.423.3] — 2026-12-18

### Correções

- **Layout:** nas abas verticais, título longo agora quebra em até 2 linhas em vez de sair cortado. Se passar disso, termina com reticências e o título inteiro aparece ao passar o mouse.

## [5.423.2] — 2026-12-18

### Correções

- **Listas de detalhe:** esvaziar uma lista (por exemplo, tirar o último extra do plano) não apaga mais a linha que outra aba incluiu depois de a tela abrir. Sai só o que esta tela recebeu.

## [5.423.1] — 2026-12-18

### Correções

- **Log de alterações:** em visão com escopo de unidade ou empresa, a tabela de gravações não aparece; fica só a linha do tempo, que já respeita o escopo. Antes, a tabela mostrava valores de outra unidade.
- **Empresas:** excluir uma empresa tira só o registro dela. O banco continua onde está, e a tela mostra onde ele fica.
- **Importação:** o detalhe de erros de uma importação sai após 15 dias, por rotina diária. O registro da importação fica.
- **Listas de detalhe:** salvar uma tela com lista de linhas (extras do plano, unidades do usuário) não apaga mais a linha que outra aba incluiu depois de a tela abrir. Sai só a linha que esta tela tirou.
- **Vincular usuário:** a resposta leva o mesmo tempo, exista ou não o cadastro.

### Atenção

- **Listas de detalhe:** a remoção de linhas passa a valer só para as linhas que a tela carregou. Quem quer apagar uma linha incluída em outra aba abre o cadastro de novo e tira a linha lá.
- **Empresas e importação:** a rotina de 15 dias e os textos novos chegam pela Central de Comando › **Código Fonte** (ou pelo "Atualizar do MadBuilder" da aba Agendamentos). Se o cliente mudou `routes/console.php` à mão, ele vê o diff antes de aplicar.

## [5.423.0] — 2026-12-17

### Novidades

- **Campos:** com **Dica ⓘ nos campos** ligada numa página do Manual do sistema, cada campo das telas vinculadas ganha um ⓘ com o texto dele na seção **Campos** da página. Campo com Dica própria fica com a dele.

## [5.422.5] — 2026-12-17

### Correções

- **Upload:** o campo Imagem vazio e estreito (ex.: `width="120px" height="120px"`) não corta mais o conteúdo: o texto fica só "Arraste uma imagem", a linha dos formatos sai e o botão Câmera cabe na caixa. Na largura padrão nada muda.

## [5.422.4] — 2026-12-17

### Correções

- **Upload:** o campo Imagem vazio com altura baixa (ex.: `height="120px"`) não corta mais o conteúdo: ícone, texto e botão Câmera cabem na caixa, que diminui a margem interna e, se faltar espaço, esconde a linha dos formatos.
- **Upload:** o campo Imagem vazio em "Somente leitura" mostra o ícone de imagem, sem o "+" que sugeria adicionar.

## [5.422.3] — 2026-12-17

### Correções

- **Tema:** a imagem de fundo do layout (Imagens do Projeto) agora aparece atrás das telas, no tema padrão e no ERP, claro ou escuro. Antes ela não carregava e o fundo da área de trabalho a cobria.

## [5.422.2] — 2026-12-17

### Correções

- **Listagem (grid):** o Novo de uma listagem embutida com `<mad-transporter>` num formulário em cortina ou janela trocava o formulário de fora pelo cadastro novo. Agora o cadastro abre por cima e o formulário de fora continua aberto.
- **Listagem (grid):** ao salvar e fechar uma cortina ou janela, a listagem de trás não mostrava o registro salvo, inclusive a embutida na janela de baixo. Agora ela é relida sozinha.
- **Combo:** com opções de texto comprido, a lista ficava mais larga que o campo, passava da borda da janela e começava fora do campo. Agora ela abre alinhada ao campo, na largura dele, e o texto quebra em linhas; no celular, não cobre mais o campo.

## [5.422.1] — 2026-12-17

### Melhorias

- **Assets:** a atualização do framework agora leva ao app o pacote de ícones Lucide 1.49 (`lucide.min.js`), no lugar do antigo. Os nomes de ícone que você já usa continuam valendo.

### Correções

- **Upload:** o campo Imagem em "Somente leitura" (ou desabilitado) agora só mostra a foto: clicar não abre a escolha de arquivo, arrastar não troca a imagem e somem girar, recortar, câmera e remover. Antes o "Somente leitura" era ignorado.
- **Upload:** nos campos Arquivo, Upload múltiplo, Avatar e Assinatura, o "Somente leitura" passa a travar a troca do arquivo como o desabilitado, e soltar um arquivo no campo travado não vale mais.
- **Assets:** telas com centenas de ícones não travam mais o navegador nos apps que ainda servem o pacote de ícones antigo.

## [5.422.0] — 2026-12-17

### Melhorias

- **Campos:** campo sem rótulo com `hint-icon` mostra a Dica num ⓘ na linha do rótulo, alinhado com os vizinhos, em vez de embaixo do campo. Quem escrevia um ponto no rótulo para ter o ⓘ pode tirar o ponto.

## [5.421.1] — 2026-12-17

### Correções

- **Permissões:** o que MCP Server › Permissões libera para um módulo com código próprio agora vale no Copilot e no MCP para quem está no grupo do módulo. Antes essa pessoa ficava sem nenhuma ação.

### Atenção

- **Permissões:** um grupo avulso com o mesmo código de um módulo deixa de receber o que MCP Server › Permissões libera para o perfil desse módulo. Para manter o acesso, libere as ferramentas para o próprio grupo na matriz.
- **Permissões:** um módulo com código `admin` deixa de contar como o perfil Admin no Copilot e no MCP: o que ele libera não passa mais por cima do que outro perfil nega.
- **Permissões:** em app com empresas, o perfil de um módulo fora do contrato da empresa da sessão não libera nada no Copilot nem no MCP.

## [5.421.0] — 2026-12-17

### Novidades

- **Detalhe:** `multi-add` no combo do editor da linha transforma o campo numa lista com caixas de marcar, busca e "Marcar todos". Cada item marcado entra como uma linha, com os outros campos iguais em todas.
- **Detalhe:** com `multi-add`, item que já está na lista é ignorado com um aviso de quantos foram; se o `before-add` recusar um item, nenhum entra e o aviso diz qual. Editar uma linha continua com o combo de um valor.

### Correções

- **Campos:** no tema escuro, a caixa de marcar marcada mostra o visto. Antes ficava só um quadrado claro.

## [5.420.0] — 2026-12-17

### Novidades

- **Formulário:** `<mad-btn hint-icon>` mostra a Dica do botão num ⓘ sempre à vista ao lado dele, que abre com o mouse, o foco ou o toque, também no celular. Tocar no ⓘ não executa o botão.

## [5.419.0] — 2026-12-17

### Correções

- **App gerado:** a página feita no Studio sobre a tabela de usuários não mostra, não busca, não ordena e não exporta a senha embaralhada nem o segredo de dois fatores, nem pela API REST. Tokens e chaves das outras tabelas do framework também.
- **Formulário:** salvar essa página não grava a senha nem o dois fatores. Trocar a senha e o dois fatores continua pelas telas do próprio framework.
- **App gerado:** o agente de IA do app também deixa de ler os tokens e as chaves das tabelas do framework.

### Atenção

- **App gerado:** vale depois de publicar o projeto de novo pelo MadBuilder. A coluna que já estava na página continua lá, mas sai vazia. Código seu que lê a senha pelo Model de usuários do framework continua igual.

## [5.418.1] — 2026-12-17

### Correções

- **Combo:** em app com empresas ou Multi-unidade, combo, busca, filtro, gráfico e kanban sobre unidades, empresas e vínculos de usuário mostram só os da empresa da sessão e os da própria pessoa. Antes apareciam os de outros clientes.

### Atenção

- **App gerado:** código seu que lê unidades, empresas ou vínculos pelo Model segue a mesma regra. Para ler todos, use `Unit::unfiltered()`, `Tenant::unfiltered()` ou `UserUnit::unfiltered()`. Quem abre as telas Usuários, Unidades ou Empresas continua vendo todos.
- **App gerado:** cópia editada no Studio do `Unit.php`, `Tenant.php` ou `UserUnit.php` não recebe a correção. Abra a cópia, clique em **Baixar arquivo** se quiser guardar a sua mudança, clique no ícone **Reverter para o template original**, confirme em **Reverter** e publique o projeto completo; se ainda precisar da sua mudança, refaça-a depois.

## [5.418.0] — 2026-12-17

### Novidades

- **App gerado:** `php artisan mad:log E-7K2Q9` mostra no terminal o erro daquele código, e `php artisan mad:log --ultimos=5` mostra os últimos erros, mesmo quando ninguém consegue entrar no app. Sai com a mesma máscara da tela Log do Laravel; `--completo` traz o rastro inteiro.

### Melhorias

- **App gerado:** a tela Log do Laravel e o `mad:log` escondem também o valor que o banco cita no erro, como o CPF de um registro duplicado, e os argumentos do rastro. A tabela e a coluna continuam aparecendo.

### Correções

- **App gerado:** na tela Log do Laravel, um erro de banco não esconde mais o usuário, a rota e o rastro que vinham depois do comando SQL, e a busca traz a entrada inteira, com o rastro.

## [5.417.2] — 2026-12-16

### Correções

- **Autenticação:** ninguém entrava no app quando a tabela que liga usuário e unidade também tinha a coluna `tenant_id`. O login, o login pela API e a troca de empresa e de unidade voltam a funcionar.

### Atenção

- **Autenticação:** cópia editada no Studio do `User.php`, `SessionProfile.php`, `ChangeTenantForm.php` ou `SwitchUnitForm.php` não recebe a correção. Abra a cópia, clique em **Baixar arquivo** se quiser guardar a sua mudança, clique no ícone **Reverter para o template original**, confirme em **Reverter** e publique o projeto completo; se ainda precisar da sua mudança, refaça-a depois. **Restaurar**, em **Arquivos customizados**, também traz a correção, mas mantém a cópia, que deixa de receber as próximas versões.

## [5.417.1] — 2026-12-16

### Correções

- **Permissões:** ao cadastrar um programa em **Administração › Programas**, a lista **Controller** ainda oferecia, no Teste Online, a tela que acabava de ser excluída no MadBuilder. Agora ela some da lista logo após a exclusão.

## [5.417.0] — 2026-12-16

### Novidades

- **Ajuda:** o Manual do sistema tem a opção Esconder “Abrir a Ajuda”, em Opções do manual, no Studio. Ligada, o link sai da ajuda da tela (botão ?); “Abrir a página inteira” continua. Vem desligada.

### Melhorias

- **Navegação:** Ctrl, Cmd ou Shift + clique num link do menu ou de uma tela abre outra guia ou janela, como num link comum. Antes trocava a tela atual.

### Correções

- **Ajuda:** com um formulário aberto em cortina lateral ou modal, os links da ajuda da tela abriam a Ajuda atrás do formulário e a listagem sumia. Agora abrem em nova guia, e o que foi digitado fica como estava.

## [5.416.0] — 2026-12-16

### Novidades

- **Listagem (grid):** novo transformador Cor para a coluna que guarda o código de uma cor, como `#2196F3`. `<mad-col transform="color">` desenha a amostra, com o código na dica, e `transform="color-label"` mostra o código ao lado.
- **Listagem (grid):** a coluna de cor vale também nos cartões do celular e no Detail Form. Vazio fica vazio, o que não é cor aparece como texto, e Excel, CSV e PDF levam o código.

## [5.415.0] — 2026-12-16

### Melhorias

- **MCP:** o filtro da consulta salva aceita o operador ILIKE, que busca o texto sem diferenciar maiúsculas de minúsculas, como `nome ILIKE :nome`. Funciona em todos os bancos; no PostgreSQL o LIKE diferencia.

## [5.414.0] — 2026-12-16

### Melhorias

- **Chat:** com o chat pela nuvem do MadBuilder, o Chat IA pede o modelo do OpenRouter escolhido em Preferências › IA. O MadBuilder usa esse modelo quando ele está liberado para o chat.

### Correções

- **Chat:** com chave própria do OpenRouter ou da Anthropic em Preferências › IA, o Chat IA ia pela nuvem do MadBuilder, no modelo padrão dela. Agora roda no próprio app, com a sua chave e o modelo escolhido.
- **Chat:** o Consumo de IA gravava o modelo configurado no app, mesmo quando a resposta vinha de outro modelo. Agora grava o modelo que respondeu, informado pelo provedor ou pelo MadBuilder.

## [5.413.1] — 2026-12-16

### Correções

- **Chat:** a tela Consumo de IA mostrava custo 0,000000 em app com MySQL ou MariaDB, porque o banco arredondava o custo. Agora grava as casas decimais; registros antigos ficam como estavam.
- **Chat:** com o chat pela nuvem do MadBuilder (o padrão dos apps publicados), o custo informado pelo OpenRouter agora aparece no Consumo de IA. Antes aparecia 0,000000 em qualquer banco.

## [5.413.0] — 2026-12-16

### Novidades

- **Campos:** a dica do campo (`hint`), no ⓘ e embaixo, aceita HTML: imagem, lista, tabela, negrito e parágrafo. A imagem se ajusta à largura e o que não é formatação (script, `on*`, `javascript:`) é tirado antes de aparecer.
- **Campos:** imagem do projeto na dica, escrita como `images/logo.png` (a forma que o Studio insere), aparece em qualquer tela, como no `<mad-image>`.

### Melhorias

- **Campos:** dica de texto com quebra de linha mostra as linhas também embaixo do campo, como já acontecia no ⓘ.

## [5.412.1] — 2026-12-15

### Correções

- **Formulário:** no app publicado, o lápis da grade da própria tela ainda abria o registro numa segunda cortina ou modal por cima, e a grade de baixo ficava com o valor antigo. Agora troca a janela no lugar.

## [5.412.0] — 2026-12-15

### Novidades

- **Formulário:** `->resetScreen()` no `MadResponse` deixa a cortina, o modal ou a página aberta depois de salvar e volta a tela como no Novo: campos limpos, sem o registro, e a grade da própria tela relida com a linha gravada.

### Melhorias

- **Formulário:** o lápis da grade que abre a mesma tela de dentro da cortina ou do modal troca a janela no lugar, em vez de empilhar outra igual por cima.

## [5.411.1] — 2026-12-15

### Correções

- **Permissões:** o On Change com argumento entre aspas, como `mad:change="onFiltro('nome')"`, também deixa de ser permissão: o perfil só com Visualizar não leva mais 403 ao mudar o campo. Republique o app para a caixinha antiga sair.

## [5.411.0] — 2026-12-15

### Correções

- **Permissões:** métodos ligados no Blade só a reações da tela (`mad:change`, `on-change` da coluna, `on-seek`, `on-range-change`) deixam de ser permissão: somem de Perfis e Grupos e o perfil só com Visualizar não leva mais 403 ao mudar um campo, escolher um registro ou trocar o período.

### Atenção

- **Permissões:** o mesmo método também num botão, ou com `#[MadPermission('Rótulo')]`, continua permissão. Se uma reação grava dados e deve ser restrita, dê um rótulo a ela. Republique o app para as caixinhas antigas saírem.

## [5.410.0] — 2026-12-15

### Novidades

- **Menu:** os atalhos da barra do topo (Atalho no topo e módulos com posição Dropdown) podem mostrar o nome ao lado do ícone, com a opção **Nome nos atalhos do topo** em Propriedades do projeto › Layout. Desligada, continua só o ícone.

## [5.409.0] — 2026-12-15

### Novidades

- **Detalhe:** no `<mad-detail-form>` e no `<mad-field-list>`, `total-target="valor_total"` na coluna com soma ou contagem leva o total ao campo do formulário principal ao incluir, editar ou remover uma linha, sem código.

## [5.408.0] — 2026-12-15

### Melhorias

- **Detalhe:** no `<mad-detail-form>`, a coluna sem formato cujo campo do item é `<mad-money-field>` mostra o símbolo dele, como R$, na linha e no total, sem `money="R$"` em cada `<mad-col>`. Formato escrito na coluna continua valendo.

## [5.407.2] — 2026-12-15

### Correções

- **Permissões:** nos cadastros de Perfil, Grupo e Programa, desmarcar uma ação na barra "Nas linhas à mostra:" deixava a tela marcada sem nenhuma ação, o que vale todas as ações. Agora a tela que fica sem ação também é desmarcada.

## [5.407.1] — 2026-12-15

### Correções

- **Listagem (grid), kanban e dashboard:** o `filter-op` de um campo da barra de filtros se perdia ao Recarregar a listagem ou ao filtrar o kanban e o dashboard, e o filtro voltava ao padrão, como buscar por pedaço. Agora vale sempre.

## [5.407.0] — 2026-12-15

### Novidades

- **Campos:** `<mad-field-list>` ganha `height` (ex.: `height="320"`, mesmas medidas da Altura do Detail Form): a lista para nessa altura e as linhas rolam por dentro, com o cabeçalho em cima e os totais e o "Adicionar linha" sempre à vista embaixo.

## [5.406.0] — 2026-12-15

### Novidades

- **Formulário:** as condições de campo (`readonly-when`, `disabled-when`, `required-when`, `visible-when`) aceitam `{#saved}`: `1` ao editar um registro salvo, `0` no cadastro novo. Ex.: `readonly-when="{#saved} == 1"` trava a Empresa ao editar.

## [5.405.1] — 2026-12-15

### Correções

- **Menu:** no menu lateral, o primeiro submódulo de cada módulo, quando tinha **Tela ao clicar**, pedia dois cliques para abrir a tela. Agora ele começa fechado e o primeiro clique abre a tela. Submódulo sem tela continua igual.

## [5.405.0] — 2026-12-15

### Novidades

- **Listagem (grid), kanban e dashboard:** um campo da barra de filtros pode ter o Nome numa coluna de tabela ligada, como `pessoa->celular` ou `pessoa->pais->nome` (até 5 níveis), e filtra sozinho, sem regra escrita à mão. Texto busca por pedaço, número ignora o que não é número e campo vazio não filtra. Um caminho que não existe é ignorado, sem derrubar a tela, e as telas que já filtravam com regra própria continuam iguais.

## [5.404.0] — 2026-12-15

### Novidades

- **Campos:** `<mad-checklist-field>` e `<mad-dbchecklist-field>` ganham `filter-by`, `filter-map` e `filter-label`: uma opção na barra mostra só os itens ligados às marcas de outro checklist do formulário. As marcas escondidas continuam valendo.
- **Permissões:** no cadastro de Perfil, a aba Programas extras ganha "Só telas dos grupos marcados", que mostra só as telas dos grupos marcados na aba Grupos, sem precisar salvar.

### Melhorias

- **Permissões:** nos cadastros de Perfil, Grupo e Programa, a lista com ações por linha ganha uma barra que marca ou desmarca cada ação (Visualizar, Editar, Excluir…) em todas as linhas à mostra, marcando a linha junto.

### Correções

- **Permissões:** nos cadastros de Perfil, Grupo e Programa, marcar uma ação numa linha desmarcada agora marca a linha, e desmarcar a linha limpa as ações dela. Antes, no Perfil e no Programa, a ação sumia ao salvar, sem aviso.
- **Tema:** no tema escuro, o botão "Mostrar somente selecionados" do checklist, quando ligado, ficava com o ícone branco sobre fundo claro.

## [5.403.0] — 2026-12-15

### Novidades

- **Detalhe:** `<mad-detail-form>` ganha `height` (ex.: `height="320"`, mesmas medidas da Altura do Checklist): a lista de itens para nessa altura e rola por dentro, com o cabeçalho parado. Ao incluir, ela mostra o item novo.

## [5.402.2] — 2026-12-14

### Correções

- **Listagem (grid):** as setas de página anterior e próxima página da paginação (na listagem, no `<mad-pagination>` e no detalhe com `per-page`) mostram a dica ao passar o mouse e têm esse nome no leitor de tela, no idioma do app. Antes eram só um ícone, sem nome.

## [5.402.1] — 2026-12-14

### Correções

- **Listagem (grid):** numa estrutura de dados, um campo de filtro que não é coluna dela, tratado à mão na busca, dava "Unknown column". Agora o filtro automático usa só as colunas da estrutura, e texto busca por pedaço, como nas tabelas. Vale também para kanban, calendário e painel.

## [5.402.0] — 2026-12-14

### Novidades

- **Detalhe:** campo do `<mad-detail-fields>` com `keep-value` ("Repetir no próximo item") já vem com o valor do item anterior depois de Adicionar, e o combo que depende dele carrega as opções certas. Ao salvar o formulário, a repetição recomeça do zero.

## [5.401.1] — 2026-12-14

### Correções

- **Menu:** desde a 5.400.1, os ícones postos direto na barra do topo, como o atalho no topo, apareciam sem a **Cor** do item. Agora mostram a cor em repouso, no tema claro, como os grupos da barra. Escolha uma cor que contraste com o fundo da barra.

## [5.401.0] — 2026-12-14

### Novidades

- **MCP:** a estrutura de dados do MadBuilder passa a ser lida pelo assistente: listar, ler, consultas salvas e contas, com os mesmos filtros e proteções das tabelas. Ela é só leitura: o assistente não inclui, altera nem exclui nela.

## [5.400.1] — 2026-12-14

### Correções

- **Menu:** o atalho no topo da barra mostrava o ícone na **Cor** do item, com pouco contraste sobre o botão. Agora o ícone do atalho segue o tema; a **Cor** continua valendo nos outros menus.

## [5.400.0] — 2026-12-14

### Novidades

- **Menu:** a **Cor** do item, escolhida no Editor de menus, passa a pintar o ícone no menu do app. Vale no tema claro, com o ícone em repouso; com o mouse, no item ativo e no tema escuro, o ícone segue o tema.

## [5.399.0] — 2026-12-14

### Melhorias

- **Listagem (grid):** campo de filtro com `mask`, como o celular, agora acha também o número gravado sem a máscara (só dígitos). Com `strip-mask` no campo de filtro, procura só o valor sem máscara.

## [5.398.0] — 2026-12-14

### Novidades

- **Detalhe:** o `<mad-detail-form>` ganha o evento **Ao totalizar** (`on-totalize`), como a Lista de itens. Ao incluir, editar ou remover uma linha, o método recebe os totais (`<campo>_sum_value`) e pode atualizar o Total do formulário na hora.

## [5.397.0] — 2026-12-14

### Novidades

- **MCP:** a consulta salva pode contar os registros ou somar, tirar a média, o mínimo ou o máximo de uma coluna numérica. O assistente recebe só o número, com os mesmos filtros.
- **MCP:** o filtro da consulta salva pode usar um parâmetro, como `preco >= :preco_min`. O valor que o assistente manda entra só como dado; parâmetro opcional que não vier tira o filtro.

### Correções

- **MCP:** filtro de consulta salva em coluna que o MCP não mostra agora dá erro. Antes ele filtrava por esse dado escondido.

## [5.396.1] — 2026-12-14

### Correções

- **Campos:** no "Preencher valor quando", digitar 10 nos dias de `addDays({data}, {dias})` preenchia a data com 1 dia. Agora a conta acompanha os campos que o valor lê enquanto a regra vale; a data digitada à mão só muda com `fill-overwrite`.

## [5.396.0] — 2026-12-14

### Novidades

- **Campos:** a coluna de combo da Lista de itens aceita Preenchimento de campos: com `<fill>` dentro do `<mad-field-list-column type="dbcombo">`, escolher o registro preenche outras colunas da mesma linha, como o Preço da peça escolhida.

## [5.395.1] — 2026-12-13

### Correções

- **Listagem (grid):** o bloco de filtros na lateral mostrava "1 ativos" com um filtro aplicado (em espanhol, "1 activos"). Agora mostra "1 ativo".

## [5.395.0] — 2026-12-13

### Novidades

- **Listagem (grid):** a coluna da listagem e do Detalhe ganhou "Visível para": com `visible-groups` e `visible-users` no `<mad-col>`, só os grupos e logins escolhidos veem a coluna. Para os outros ela some do cabeçalho, das células, do seletor de colunas, do total e das exportações, a busca e a ordenação deixam de usar o campo dela e, no Detalhe, o valor não vai para a tela e o Salvar mantém o que está gravado.

## [5.394.0] — 2026-12-13

### Novidades

- **Detalhe:** no modo inline, `add-position="inline"` no `<mad-detail-form>` põe o botão Adicionar na mesma linha dos campos, à direita do último. Em tela estreita o botão desce para baixo dos campos.

## [5.393.5] — 2026-12-12

### Correções

- **Listagem (grid):** numa listagem com código e uma coluna de texto em que só alguns valores têm várias palavras (nomes de países, por exemplo), o código ficava com um quarto da tabela. Agora o texto fica com a sobra e o código fica estreito.

## [5.393.4] — 2026-12-12

### Correções

- **Cobrança:** agendar ou desfazer um downgrade depois de a renovação sair agora cancela também no provedor o Pix ou o boleto da renovação anterior.
- **Cobrança:** quando o provedor recusa ou não responde ao cancelar a cobrança de uma fatura anulada automaticamente, ou no cancelamento da assinatura, o dono passa a ver no histórico da assinatura "A cobrança da fatura X continua valendo no provedor; cancele no painel do provedor".

### Atenção

- **Cobrança:** a fatura é anulada e a renovação é reemitida mesmo quando o provedor falha. Ao ver o alerta, cancele a cobrança no painel do provedor; se o cliente pagar a antiga, o valor vira crédito.
- **App gerado:** as correções desta versão ficam no app, que o Atualizar framework não altera. App já publicado recebe pela Central de Comando › **Código Fonte** ou publicando o projeto de novo.

## [5.393.3] — 2026-12-12

### Correções

- **Tema:** a tela aberta num quadro segue a cor de fundo do tema também no modo claro. Antes, num tema claro colorido, um fundo branco aparecia liso por um instante antes do conteúdo.

### Atenção

- **App gerado:** a correção fica no app, que o Atualizar framework não altera. App já publicado recebe pela Central de Comando › **Código Fonte** ou publicando o projeto de novo.

## [5.393.2] — 2026-12-12

### Correções

- **Correio:** com as empresas no mesmo banco, abrir uma conversa recebida (no Para ou em Cc) agora a marca como lida, e o favorito, o arquivar e a lixeira voltam a funcionar.
- **Cobrança:** trocar de plano ou de extra com outra proposta em aberto, ou recomeçar o período (troca de ciclo, volta de quem estava fora), agora cancela também no provedor o Pix ou o boleto da fatura anulada.
- **Cobrança:** quando um provedor não responde a tempo ao cancelar uma cobrança, as outras cobranças dele no mesmo clique não esperam de novo: ficam no log como sem resposta.

### Atenção

- **Cobrança:** se o provedor recusar ou não responder, a fatura é anulada mesmo assim e a falha fica só no log. A renovação reemitida (downgrade agendado, ou desfeito depois de ela sair) ainda não cancela no provedor.
- **App gerado:** as correções desta versão ficam no app, que o Atualizar framework não altera. App já publicado recebe pela Central de Comando › **Código Fonte** ou publicando o projeto de novo.

## [5.393.1] — 2026-12-12

### Correções

- **Tema:** a tela aberta num quadro (como as abas internas) abre já com o tema escolhido e o modo escuro, sem piscar o layout claro.

### Atenção

- **App gerado:** a correção fica no app; app já publicado recebe pela Central de Comando › **Código Fonte** ou publicando o projeto de novo.

## [5.393.0] — 2026-12-12

### Novidades

- **Upload:** `mad_download_url()` ganha `user:` para dizer de quem é o link quando ele é montado fora de uma tela, como numa fila, no agendador ou num comando.

### Correções

- **Upload:** o link de download ou de prévia de um arquivo agora abre só para a pessoa que abriu a tela. Antes, quem recebia o link colado num chat ou e-mail abria o arquivo por até 7 horas, mesmo sendo de outra empresa.
- **Upload:** os anexos do `<mad-attachments>`, os arquivos do `<mad-multi-file-field>` e os da coluna de arquivos do `<mad-field-list>` também conferem o registro dono: quem perdeu o acesso ao registro não abre o arquivo pelo link antigo.
- **Permissões:** a linha do tempo de alterações não mostra mais registros de outra unidade ou empresa quando a tabela tem um filtro de acesso próprio, lê várias unidades ou está sem unidade com a leitura fechada.
- **Permissões:** o painel da administração conta só as pessoas, unidades e acessos que quem abre enxerga. Antes, unidades, acessos e gráficos contavam a instalação inteira para quem não é o administrador principal.
- **Importação:** o modelo de importação só abre, salva e baixa para quem tem acesso a ele.
- **Permissões:** nas Preferências, as buscas de pessoas e grupos (manutenção e bloqueio do chat) recusam ao salvar um item que não existe ou que quem salva não enxerga. Os itens já gravados seguem valendo.
- **Upload:** a foto de Minha conta é conferida ao salvar: só PNG, JPEG ou WebP de até 5 MB. Arquivo que não é imagem é recusado no campo e a foto anterior fica.
- **Importação:** o histórico guarda o número da linha e o erro, sem copiar os dados da linha da planilha.
- **Importação:** "Baixar modelo" entrega o arquivo direto ao navegador, sem gravar uma cópia no servidor a cada clique.
- **Importação:** a importação livre recusa, antes de começar, um modo que não seja parcial ou atômico.
- **Importação:** o Salvar do modelo recusa campo de destino que a tabela não tem e grupo de acesso que não existe; nada é gravado.
- **Importação:** "Salvar como template" abre com as linhas do mapeamento, como na edição. Antes, salvar sem mexer gravava linhas escondidas.
- **Importação:** salvar de novo o modelo sem mexer no mapeamento nem enviar outro CSV mantém o arquivo enviado. Antes, o CSV gerado trocava o enviado.
- **Permissões:** o Salvar de um programa já cadastrado confere a permissão de Editar. Antes conferia a de Incluir.
- **Log:** as telas de log mostram títulos e rótulos traduzidos, e as que têm data (acessos, SQL, requisições, alterações) mostram o fuso no subtítulo. Sem fuso configurado, as datas são UTC.
- **Layout:** a preferência "Modo de aba única" passa a valer.
- **Rotas:** o endereço de Minha conta com `?tab=mcp` abre direto a aba do assistente, quando ela aparece.
- **Rotas:** endereço do app que não existe, aberto direto pela barra de endereço por quem já entrou, agora mostra "Página não encontrada" dentro do sistema, com o menu e o botão "Ir para o início", em vez da tela de erro em inglês.

### Atenção

- **Upload:** link de arquivo montado fora de uma tela, sem pessoa e sem registro dono, passa a dar acesso negado. Use `mad_download_url($caminho, $nome, user: $idDoUsuario)`. Tela aberta antes da atualização precisa ser recarregada para os arquivos abrirem.
- **Permissões:** em tabela com filtro de acesso próprio do app, o histórico de registros excluídos sai da linha do tempo de quem tem o filtro, e o log do app registra o aviso `mad.change_log.scope_unreadable`.
- **App gerado:** as correções de download e da linha do tempo chegam pelo Atualizar framework. As outras (painel da administração, importação, Minha conta, Preferências, programas, telas de log e modo de aba única) ficam no app, que o Atualizar framework não altera: app já publicado recebe pela Central de Comando › **Código Fonte** ou publicando o projeto de novo. A "Página não encontrada" dentro do sistema precisa das duas atualizações.

## [5.392.11] — 2026-12-12

### Correções

- **Organograma:** o campo **Buscar...** do `<mad-org-chart>` não achava nenhum cartão, qualquer que fosse o nome digitado. Agora ele destaca e centraliza os cartões achados, abre o ramo fechado e ignora maiúsculas e acentos ("operacoes" acha "Operações").

## [5.392.10] — 2026-12-11

### Correções

- **Log:** a tela do log do Laravel mascara token, senha e cookie escritos no log, na lista e na busca.
- **PHP Info:** a tela não mostra mais a senha padrão do banco, a senha do cache de sessão, nem o ambiente e os cabeçalhos do Apache.
- **Webhooks:** o detalhe da entrega mascara senha, token e CPF do corpo recebido, JSON ou texto.
- **Grupo, Perfil e Programa:** o Salvar recusa ação de programa e permissão da API que a tela não oferece. O que já estava gravado continua.
- **Token da API:** só entram permissões que alguma rota declara; o curinga `*` também é recusado quando nenhuma rota o declara.
- **Cota de IA:** a regra recusa escopo sem ID ou com ID que não existe, limite negativo e dia de reset fora de 1 a 28.
- **Perfis:** editar um perfil pelo endereço só abre perfil da plataforma, como a lista; perfil de empresa não abre nem grava por ali.
- **Usuários:** excluir e gravar usuário, e revogar token, têm permissão própria no perfil. Quem não tem a ação marcada não os usa.
- **Serviços de busca:** as rotas `/app/services/*` (busca, combo, preenchimento automático, CEP, CNPJ e cadastro rápido) passam pelo login como as telas: quem foi inativado ou tem senha vencida recebe 401.
- **Minha conta:** nome obrigatório e e-mail válido e único entre as contas, validados no servidor com as regras do cadastro de usuários.

## [5.392.9] — 2026-12-11

### Correções

- **Cobrança:** pagar a fatura vencida de uma assinatura já cancelada agora só quita a dívida: a assinatura continua cancelada, e o e-mail e a tela de confirmação dizem isso. Antes, pagar reativava a assinatura com um período novo.
- **Chat:** com o chat interno desligado nas Preferências, as telas "Nova conversa" e "Nova conversa em grupo" não abrem mais o formulário nem criam conversa, como já acontecia com o chat da barra do topo.

### Atenção

- **Cobrança:** vale também para quem a régua cancelou por falta de pagamento: para voltar, o cliente escolhe um plano e paga o ciclo cheio. Assinatura suspensa que paga a fatura continua voltando.
- **Cobrança:** isto substitui o aviso da 5.392.8 de que pagar a renovação vencida de uma assinatura cancelada a trazia de volta por um período novo.
- **App gerado:** as mudanças desta versão estão nas telas e serviços do app, que o Atualizar framework não altera. App já publicado recebe pela Central de Comando › **Código Fonte** ou publicando o projeto de novo.

## [5.392.8] — 2026-12-11

### Melhorias

- **Cobrança:** cancelar a assinatura anula a renovação ainda não paga nem vencida e cancela o Pix ou boleto dela no provedor. "Cancelar fatura" também cancela a cobrança no provedor.
- **Cobrança:** se o provedor recusar ou não responder em 10 segundos, a fatura é anulada mesmo assim e o dono vê um aviso para conferir a cobrança no painel do provedor.
- **Correio:** com várias empresas ou unidades, o correio só oferece e entrega para quem você pode ver. Antes dava para escrever ou responder a gente de outra empresa.

### Correções

- **Chat:** quem está em "Usuários não autorizados" ou "Grupos não autorizados", nas Preferências do chat, agora fica sem o chat, como a ajuda promete: o ícone some e nada do chat funciona.
- **Chat:** quem as Preferências tiram do chat não aparece mais online nem vê quem está online.
- **Chat:** o status "online" volta a aparecer no chat; desde a 5.392.4 ninguém aparecia online.

### Atenção

- **Cobrança:** o cancelamento no provedor é novo e ainda não foi exercitado em produção: confira no painel do provedor as primeiras faturas anuladas.
- **Cobrança:** no Inter, o Pix é removido; o boleto o banco baixa depois de aceitar o pedido e, até lá, ainda pode ser pago. Esse pagamento cai no alerta de pagamento inesperado.
- **Cobrança:** no Mercado Pago, o boleto é cancelado; para o Pix, a documentação do provedor não confirma o cancelamento: confira no painel.
- **Cobrança:** na Stripe, o Pix é cancelado; o boleto não pode ser cancelado antes do vencimento, então a fatura é anulada sempre com o aviso e o cliente ainda consegue pagá-lo.
- **Cobrança:** provedor próprio cadastrado no app não cancela no provedor: a fatura é anulada e o dono vê o aviso.
- **Cobrança:** assinatura em atraso que cancela mantém a renovação vencida em aberto, como dívida, e a régua deixa de mandar lembretes. Se o cliente pagar essa fatura, a assinatura volta por um período novo.
- **Correio:** em multiunidade no modo "unidade ativa", os destinatários seguem a unidade ativa, como no chat. Usuário sem vínculo de unidade deixa de ver gente de outra empresa.
- **Layout:** quem tem `shell/layout.blade.php` próprio precisa acrescentar `presence: @json($chat['reverb']['presence'] ?? null),` no `chat.reverb` do `MadTemplate.init` para o status "online" aparecer.
- **App gerado:** as mudanças desta versão estão nas telas e serviços do app, que o Atualizar framework não altera. App já publicado recebe pela Central de Comando › **Código Fonte** ou publicando o projeto de novo.

## [5.392.7] — 2026-12-11

### Correções

- **Cobrança:** quem cancela a assinatura não recebe mais a fatura do mês seguinte nem é cobrado no cartão; o cancelamento passa a valer no dia seguinte ao fim do período.
- **Cobrança:** o cliente não é mais cobrado duas vezes pelo mesmo mês quando a renovação roda em dois servidores ao mesmo tempo; sai uma fatura e uma cobrança só.
- **Cobrança:** o botão "Nota fiscal" da lista de Faturas agora baixa a nota anexada pelo dono; antes respondia "A ação não foi executada".
- **Chat:** com várias empresas ou unidades, a lista do chat mostra só as pessoas que você pode ver. Antes aparecia gente de outra empresa, e dava para abrir conversa com ela.

### Atenção

- **Cobrança:** quem cancelou no fim do período e já foi cobrado pela renovação antes desta versão precisa de estorno manual. A documentação de cobrança traz consultas, só de leitura, que listam esses casos e as renovações em dobro.
- **App gerado:** as correções desta versão estão nas telas e serviços do app, que o Atualizar framework não altera. App já publicado recebe pela Central de Comando › **Código Fonte** ou publicando o projeto de novo.

## [5.392.6] — 2026-12-11

### Novidades

- **Correio:** opção "Permitir SMTP sem criptografia" em Preferências › E-mail, e `MAIL_ALLOW_INSECURE_AUTH` no `.env`, para servidor sem TLS numa rede confiável. Vem desligada.

### Correções

- **Autenticação:** usuário com "Ativo" vazio ou fora do padrão ("n", "0", "não") não entra mais no app. Antes só "N" bloqueava, e qualquer outro valor deixava entrar.
- **Permissões:** unidade, vínculo do usuário com a unidade, empresa, licença e módulo desligados com valor fora do padrão agora ficam desligados no login, no menu, na API e nos fluxos.
- **Autenticação:** segundo fator e restrição de horário marcados com "S", "1" ou "T" agora valem. Antes só "Y" ligava, e o usuário entrava sem o segundo fator.
- **Correio:** com usuário e senha, o envio por SMTP não manda mais a senha sem criptografia quando o servidor não oferece TLS; o envio é recusado e o aviso diz o que fazer.

### Atenção

- **Autenticação:** ao atualizar, os campos de ativo e ligado são regravados como "Y" ou "N": "Y", "S", "1", "T" e "true" viram "Y"; o resto, inclusive vazio, vira "N". Quem ficou inativo sai no log do app, para reativar.
- **Autenticação:** exceção: o administrador (login admin) com "Ativo" vazio continua entrando enquanto for o único administrador ativo, e o log avisa para corrigir o cadastro. Com "n", "0", "F" ou "false", nem ele entra.
- **Correio:** app que envia com senha por servidor SMTP sem TLS, fora desta máquina, para de enviar. Use ssl:// (porta 465) ou tls:// (porta 587), ou ligue "Permitir SMTP sem criptografia". Servidor local continua igual.

## [5.392.5] — 2026-12-11

### Correções

- **Tema:** o tema "dark" do usuário abre o casco inteiro no escuro, com menu, cartão e grade, e não só o topo e o fundo. O botão sol/lua continua trocando para o claro.
- **Tema:** o tema "gradient" do usuário passa a ser claro: topo e fundo claros, item marcado do menu na cor do tema, e o degradê como destaque no módulo marcado.

## [5.392.4] — 2026-12-11

### Correções

- **Cobrança:** cancelar uma fatura com Pix, boleto ou cartão já gerado agora avisa que a cobrança continua pagável no provedor e precisa ser cancelada lá também.
- **Cobrança:** a confirmação de pagamento não mostra mais "plano ativo, pagamento confirmado" para fatura em aberto ou cancelada; agora diz que a fatura ainda não foi paga.
- **Cobrança:** cliente com contrato sem assinatura não vê mais planos que não consegue contratar; a escolha de plano avisa que a unidade ainda não tem assinatura ativa.
- **Cobrança:** extras deixam de ser vendidos na assinatura anual, onde eram cobrados pelo preço de um mês pelo ano inteiro, e quem tem extra no mensal não passa ao anual levando-o.
- **Cobrança:** comprar mais unidades de um extra cujo preço mudou desde a compra é recusado, com aviso para falar com o suporte, em vez de regravar o preço das unidades antigas.
- **Cobrança:** trocar o plano pela tela de Assinaturas é recusado enquanto houver estreia ou troca em aberto, cujo pagamento desfazia a troca sem aviso; a mensagem diz qual fatura resolver.
- **Chat:** desligar o "Chat interno" nas Preferências agora desliga o chat de verdade. Antes ele só sumia da tela, e ainda dava para conversar e ver quem estava online.
- **Chat:** enviar mensagem e marcar como lida voltam a funcionar em MySQL, MariaDB e PostgreSQL. Antes o envio mostrava erro, e reenviar duplicava a mensagem.
- **Chat:** em app com várias empresas, o status online mostra só as pessoas da própria empresa. Antes o navegador recebia nome e status de quem estava online nas outras.
- **Chat:** erro interno numa ação do chat agora mostra um aviso com o código para o suporte. Antes aparecia o erro técnico do banco, com o texto digitado.
- **Correio:** anexos do correio interno voltam a abrir. Antes o link dava "página não encontrada"; agora o arquivo baixa, só para quem participa da conversa.
- **Correio:** responder pela própria conversa agora envia o texto digitado. Antes a resposta chegava vazia, mesmo com o aviso "Resposta enviada!".
- **Correio:** o "Restaurar" da Lixeira com várias conversas selecionadas agora as tira da Lixeira. Antes ele só as marcava como lidas.
- **Documentos:** o envio passa a recusar programas e scripts (.exe, .bat, .msi, .phar e afins), como o resto do sistema; PDF, imagens e documentos de escritório continuam aceitos.
- **Documentos:** "Excluir permanentemente" na lixeira agora apaga também o arquivo guardado, os links públicos e os compartilhamentos; documento fora da lixeira não é mais excluído direto.
- **Documentos:** o limite de acessos do link público agora funciona: o link de uso único entrega o arquivo, downloads além do limite são recusados e "só visualizar" não baixa planilhas.
- **Documentos:** tirar o acesso de alguém a um documento, ou tirá-lo do grupo, agora vale no próximo clique da pessoa, sem esperar ela sair e entrar de novo.
- **Site:** quem não tem as permissões de publicar e despublicar não consegue mais pôr no ar nem tirar do ar o artigo do blog pelo formulário; corrigir o texto continua liberado.
- **Site:** a página pública do artigo do blog deixa de executar código colado no texto (script, link javascript, redirecionamento), inclusive em artigo antigo; títulos, links, imagens e listas continuam.
- **Site:** quem não tem as permissões da listagem não consegue mais marcar o contato como "em contato", "cliente" ou "sem interesse" pela ficha; anotar continua liberado.
- **Workflow:** no PostgreSQL, o passo que busca as pessoas numa lista ligada ao registro não impede mais o envio para aprovação quando o banco recusa a busca (por exemplo, texto comparado com coluna numérica). A pendência vai para quem as outras regras acharam, e a falha fica no histórico.
- **Campos:** o Editor HTML deixa de aceitar link ou imagem "javascript:" escrito com caractere invisível no meio; o resto da formatação não muda.

### Atenção

- **Cobrança:** desativar um extra ou tirá-lo do plano encerra os contratos dele: quem já o tem perde o acesso no fim do período pago, em vez de mantê-lo de graça. Revise os extras desativados antes de atualizar.
- **Cobrança:** assinaturas anuais que já têm extra continuam renovando pelo preço gravado. A documentação de cobrança traz uma consulta, só de leitura, que lista essas assinaturas para você acertar.
- **Cobrança:** recadastre no Banco Inter (webhooks do Pix e do boleto) a URL mostrada nas configurações de cobrança; ela agora leva um código secreto. A antiga segue valendo até o primeiro aviso pela nova. Trocar o APP_KEY muda a URL.
- **Documentos:** a lixeira agora é esvaziada todo dia (03:30) conforme os "Dias de retenção" das Preferências; requer o cron do agendador (schedule:run a cada minuto) ativo no servidor.
- **App gerado:** quase todas as correções desta versão estão nas telas e serviços do app (cobrança, chat, correio, documentos, site), que o Atualizar framework não altera. App já publicado recebe pela Central de Comando › **Código Fonte** ou publicando o projeto de novo.

## [5.392.3] — 2026-12-11

### Correções

- **Layout:** com a gaveta ou a janela aberta, o Tab fica nela: do último campo volta ao primeiro, e o leitor de tela não lê mais o menu e o topo que estão atrás.
- **Tema:** botão que é link, como o da página "sem permissão", mantém a cor do texto ao passar o mouse. Antes o texto ficava escuro sobre o fundo escuro.
- **Campos:** a barra padrão do editor de texto volta a ter a lista de títulos e o tamanho da letra. Barra própria escrita com `blocks fontsize` também passa a mostrar os dois.
- **Upload:** a foto de perfil com `accept="image/*"` mostra "Imagens" na dica, em vez de "*".
- **Rotas:** abrir pelo endereço uma tela que precisa de um número sem informá-lo, como uma notificação sem o número, mostra "Registro não encontrado" em vez de uma página de erro.
- **App gerado:** a ajuda das Abilities nos Tokens de API mostra o nome completo, `mad.api:<ability>`.
- **App gerado:** em Documentos, o botão Salvar de "+ Nova pasta" volta ao tamanho e à letra normais.
- **App gerado:** Módulos e Contatos do site abertos pelo endereço sem um registro mostram "Registro não encontrado", em vez de um formulário vazio que não salvava.
- **Correio:** a mensagem nova aberta pelo endereço próprio aparece num cartão com título, com os campos e os botões no estilo da caixa de mensagens.
- **Chat:** com MySQL, o Consumo de IA volta a registrar as chamadas, e o limite de uso passa a contar o gasto.
- **Tema:** no tema ERP, a fonte e as medidas do próprio tema voltam a valer em todo o casco.

### Atenção

- **Tema:** apps com o tema ERP mudam um pouco de aparência: o topo, as abas e o menu passam para a fonte IBM Plex Sans do tema, que estava sendo ignorada. Confira as telas depois de atualizar.

## [5.392.2] — 2026-12-11

### Correções

- **Workflow:** a junção que espera todos os ramos de uma divisão agora espera também os ramos que ainda não começaram. Antes, se o primeiro ramo era só um aviso, o fluxo era aprovado sem a revisão do outro ramo.
- **Workflow:** dois envios simultâneos do mesmo registro ao fluxo, em PostgreSQL ou MySQL, abrem uma aprovação só; o segundo recebe "Registro já está em aprovação". Antes abriam duas, com pendências e avisos em dobro.
- **Workflow:** redistribuir uma pendência só aceita pessoa ativa da empresa da pendência. Antes ela podia ir para alguém de outra empresa, que recebia o aviso com o registro, ou para um usuário inativo.
- **Workflow:** a escalada por prazo que não encontra ninguém, e o fluxo cuja versão foi apagada, registram a falha uma vez no histórico, e não a cada 15 minutos. Corrigido o destino, a escalada acontece na passada seguinte.
- **Workflow:** a mensagem de fluxo não encontrado mostra o caminho dentro do app, sem a pasta do servidor.
- **Workflow:** o link externo vencido registra a expiração uma vez no histórico, mesmo depois de limpar o cache.
- **Banco por empresa (Dedicado):** o job da fila roda no banco da empresa que o disparou. Antes todo job lia e gravava no banco principal. Se o banco da empresa não estiver mais disponível, o job falha sem gravar no principal.
- **Banco por empresa (Dedicado):** a sessão só abre o banco da própria empresa. Se o banco da sessão não for o da empresa dela, ou se a empresa estiver desativada, a sessão é encerrada e volta ao login com o aviso.
- **Central de Comando:** na aba Jobs, Retentar, Retentar falhados, Descartar e Limpar falhados agora agem nas falhas que a aba lista. Antes respondiam sucesso e as falhas continuavam na lista.
- **Agente de IA:** o log de alterações das gravações do Copilot e do MCP registra o que foi ao banco. Antes mostrava a empresa ou o dono enviados no pedido, que o servidor descarta ou substitui.

## [5.392.1] — 2026-12-11

### Correções

- **Autenticação:** o link de redefinição de senha, o convite e os demais links por e-mail saem no endereço do app (`APP_URL`). Antes, um pedido com domínio forjado mandava o token para fora do app.
- **App gerado:** a Central de Comando só roda ação pelo botão. Um link aberto com a sessão do dono não executa nada, e Executar agora só roda tarefa da lista de agendamentos.
- **App gerado:** na Central de Comando, Consultar o MadBuilder só grava migration, seeder e carga em `database/`, e Aplicar não grava código em `public/`, `config/` nem `.env`. Trocar de banco ou empresa exige o administrador do dono.

### Atenção

- **App gerado:** confira o `APP_URL` do `.env`: os links por e-mail usam o domínio dele. Com `localhost`, continuam no domínio em que o app foi aberto.

## [5.392.0] — 2026-12-11

### Novidades

- **Listagem (grid):** `visible-when` na `<mad-col>` da listagem, como já havia no detalhe. A coluna e o título continuam; nas linhas em que a condição não vale (`{tipo} == 'A'`, com os campos da própria linha) a célula fica vazia na tela, nos cartões e nas exportações em PDF, planilha e CSV.

## [5.391.0] — 2026-12-10

### Novidades

- **Combo de banco (`<mad-dbcombo-field>`):** `allow-edit="true"` põe um lápis ao lado do `create` (+) que abre o cadastro do registro escolhido, em edição. Ao salvar, o rótulo da option troca no lugar e os campos preenchidos pelo registro atualizam. Desligado por padrão; sem permissão do cadastro, o lápis não aparece e a origem não é assinada.

## [5.390.2] — 2026-12-10

### Correções

- **Calendário:** a agenda com uma coluna por recurso (sala, técnico, equipamento) configurada na seção **Timeline de recursos** do painel agora aparece. Antes a página abria como calendário comum e as colunas só vinham com `<mad-calendar-resource>`.

## [5.390.1] — 2026-12-10

### Correções

- **Combo:** campo preenchido pelo `<fill>` do combo num select agora atualiza na hora o `visible-when` e as outras condições que dependem dele. Antes a aba ou o campo condicionado ficava uma escolha atrasado.
- **Formulário:** ao abrir um registro salvo, o campo preenchido pelo `<fill>` do combo que não é coluna da tabela agora já vem com o valor, e as condições dele valem sem precisar trocar o combo.

## [5.390.0] — 2026-12-10

### Novidades

- **Detalhe:** o Editar e o Remover padrão das linhas do `<mad-detail-form>` ganham `edit-visible-groups`, `edit-visible-users`, `remove-visible-groups` e `remove-visible-users`. Quem não está liberado não recebe o botão, e o Salvar não grava a alteração nem a remoção de item já gravado.

## [5.389.0] — 2026-12-10

### Novidades

- **Listagem (grid):** ações da linha (`<mad-act>`, `<mad-nav>`, `<mad-del>`, também no detalhe do formulário) ganham `visible-groups` e `visible-users`. Quem não está liberado não recebe o botão e a ação é recusada se for chamada. Vale junto com o "Exibir quando…".

## [5.388.6] — 2026-12-10

### Correções

- **Traduções:** a janela de erro ao salvar ou excluir mostra o título no idioma de quem usa o app (inglês, espanhol, português ou português de Portugal). Antes o título saía em português ("Erro ao salvar") e só o texto vinha traduzido.

## [5.388.5] — 2026-12-09

### Correções

- **Permissões:** campo do bloco de filtros com "Somente leitura para" abre no valor padrão para quem está travado, mesmo com outro valor no endereço da tela, no filtro lembrado ou numa visão salva. Antes esses caminhos trocavam o filtro travado.

### Atenção

- **Listagem (grid):** link de outra tela que abre a listagem já filtrada não troca mais, para quem está travado, o campo com "Somente leitura para": ele fica no valor padrão. Para os outros usuários o link filtra como antes.

## [5.388.4] — 2026-12-09

### Correções

- **Listagem (grid):** campo de filtro com valor padrão (ex.: o usuário logado) que você limpa e pesquisa continua em "Todos", e a lista vem sem esse filtro em todas as páginas. Antes o campo voltava ao padrão e a página seguinte vinha filtrada, às vezes vazia.
- **Permissões:** campo do bloco de filtros com "Somente leitura para" não pode ser trocado nem limpo por quem está travado, nem com a requisição alterada. O filtro fica com o valor que a tela deu.

## [5.388.3] — 2026-12-09

### Correções

- **Listagem (grid):** o primeiro registro salvo na cortina, numa lista que abriu vazia, deixa as colunas como ao reabrir a tela. Antes a coluna "Cod." ficava com um terço da largura até recarregar.
- **Listagem (grid):** a sobra da largura vai para o título do registro, não para uma coluna alinhada à direita ou ao centro, nem para o texto vindo de outra tabela (ex.: "Tipo"). Antes o título quebrava em duas linhas e o código parecia enorme.
- **Listagem (grid):** com o código e uma coluna de uma palavra só (ex.: "Cod." + "Tipo"), o código fica estreito e a outra coluna fica com o resto da largura.

### Atenção

- **Listagem (grid):** se a sobra deve ficar numa coluna alinhada à direita ou vinda de outra tabela, marque nela "Ficar com a sobra da largura" (`grow`).

## [5.388.2] — 2026-12-09

### Correções

- **Listagem (grid):** campo do bloco de filtros com valor padrão (`default`, `:default="session('userid')"`, `value`) agora filtra a lista desde a abertura. Antes a primeira página listava tudo (ex.: "1–15 de 25") e só a página 2 aplicava o filtro, vindo vazia ou com outro total.
- **Listagem (grid):** "Limpar filtros" volta o campo para o valor padrão e a lista com ele, como na abertura. O padrão do campo não aparece mais como "Filtros da sua última visita".

### Atenção

- **Listagem (grid):** listagem com valor padrão em campo de filtro passa a abrir já filtrada por ele. Se a tela deve abrir com todos os registros, deixe o campo sem valor padrão.

## [5.388.1] — 2026-12-09

### Atenção

- **Campos:** no Checklist e no DB Checklist, a caixa de marcar/desmarcar todos sai do fim da barra, à direita, e passa para o cabeçalho da lista, na mesma coluna das caixas das linhas. Nada a configurar.

## [5.388.0] — 2026-12-09

### Novidades

- **Menu:** o menu lateral, o superior e o dropdown desenham a **linha separadora** entre itens (`<menuitem type="separator"/>` no menu.xml). Menu sem separador fica igual. Separador no começo, no fim ou dobrado não aparece, e some junto com o grupo que fica vazio para o usuário. Item de tipo que este framework não conhece é ignorado, em vez de sair vazio.

## [5.387.5] — 2026-12-09

### Melhorias

- **Campos:** no Checklist e no DB Checklist, a caixa de marcar/desmarcar todos, à direita da barra, mostra a dica "Marcar/desmarcar todos" ao passar o mouse e tem esse nome no leitor de tela, no idioma do app.

### Atenção

- **Campos:** no `<mad-dbchecklist-field>` e no `<mad-dbcheckbox-group-field>` cuja lista o código troca com `setItems()`, o Salvar passa a recusar marca de item que não está na lista mostrada, com "Um dos itens marcados não pode ser gravado". Antes aceitava qualquer item da tabela. Sem `setItems()` nada muda; para aceitar outro item, inclua-o na lista.

## [5.387.4] — 2026-12-08

### Correções

- **Chat:** a reação aceita só os emojis do seletor; HTML é recusado e não é gravado.
- **Chat:** anexo HTML e SVG baixa em vez de abrir no domínio do app; imagem e PDF seguem abrindo.
- **Documentos:** cada ação confere a permissão do documento (detalhe, permissões, links e excluir de vez exigem o nível certo).
- **Documentos:** "Desativar" um link público agora desativa de verdade e avisa "Link desativado!".

### Atenção

- **Documentos:** quem tinha só "ver" deixa de gerir o documento; documento com permissão cadastrada some da lista de quem não tem nível. Quem não restringiu nada vê como antes.

## [5.387.3] — 2026-12-08

### Correções

- **Cobrança:** um plano sem preço num ciclo (por exemplo, só com preço mensal) podia ser contratado nesse ciclo por R$ 0,00 pela revisão da troca, e o cliente ainda ganhava crédito. Agora o ciclo sem preço fica fora de venda, para o cliente e para o dono. Preço 0 gravado continua sendo grátis.
- **Cobrança:** quem assinou e ainda não pagou a primeira fatura liberava o período inteiro pedindo um extra e cancelando, ou pagando só o extra; o dono anular essa fatura também liberava. Agora a compra de extras espera o primeiro pagamento, e só o pagamento do plano libera o período.
- **Cobrança:** com a assinatura suspensa ou o período vencido, comprar um extra custava R$ 0,00 e reativava a assinatura sem fatura. Agora a compra de extras pede a assinatura em dia, e também não é vendida no período de teste. Para voltar, o cliente escolhe o plano e paga o ciclo.

### Atenção

- **Cobrança:** "Estender validade" não libera o acesso de uma assinatura que nunca pagou a primeira fatura, nem quando essa fatura foi anulada. Para dar acesso sem cobrança, use "Conceder cortesia".

## [5.387.2] — 2026-12-08

### Correções

- **App gerado:** o instalador web só avança depois de conferir o token no servidor e não mostra mais a senha do banco já configurada. Em branco, o campo usa a senha do `.env`.
- **App gerado:** o "Testar conexão" do instalador diz o motivo em uma frase (usuário ou senha, banco inexistente, servidor fora de alcance) e desiste em poucos segundos, em vez de ficar preso.

### Atenção

- **App gerado:** app publicado que ainda não passou pelo instalador: instale logo ou publique de novo para levar o instalador corrigido. Se ele ficou aberto na internet sem instalar, troque a senha do banco dele.

## [5.387.1] — 2026-12-07

### Correções

- **Listagem (grid):** numa listagem agrupada, o registro salvo no formulário agora aparece no grupo certo, com o título do grupo, a contagem e os subtotais atualizados. Antes ele ficava solto no topo da lista até recarregar a página.

## [5.387.0] — 2026-12-07

### Novidades

- **Combo:** a Hierarquia do `<mad-dbcombo-field>` pode ser montada pelo código, sem coluna pai: com `code-column="codigo"` e `code-mask="9.99.999"`, a conta 1.01.001 fica dentro de 1.01.000, e esta dentro de 1.00.000 — na lista, na busca e no valor salvo.
- **Combo:** "Pode ser escolhida quando" na Hierarquia: `selectable-column="tipo"`, `selectable-op="not-in"` e `selectable-values="T"` decidem quais itens entram no campo (ex.: conta Título não entra), no lugar de "ter filhas". O Salvar confere de novo.

## [5.386.0] — 2026-12-07

### Novidades

- **Field List:** nova coluna do tipo **Hora** (`type="time"`), com o mesmo seletor de hora do campo Hora do formulário. A célula mostra `08:30`, o banco grava `08:30:00` e, ao editar um registro salvo, a hora volta certa. O Salvar recusa hora que não existe (como `25:00`), apontando a linha.

## [5.385.0] — 2026-12-06

### Novidades

- **Permissões:** "Somente leitura para" no campo: `readonly-groups="vendas"` (código do grupo) e/ou `readonly-users="joao.silva"` listam os grupos ou logins que veem o campo, mas não podem alterar. Para eles o campo aparece desabilitado, com o valor, e o Salvar confere no servidor e mantém o valor do banco, mesmo que o envio venha alterado; no cadastro novo vale o Valor padrão do campo. Os outros editam, e o administrador sempre edita.

## [5.384.0] — 2026-12-06

### Novidades

- **Layout:** a tela em modal pode abrir no topo, centralizada na horizontal e colada em cima da tela: `protected static string $modalPosition = 'top';` na tela, ou `position="top"` no `<mad-modal>`. No celular a janela cabe na altura da tela; arrastar continua valendo. Sem a opção, a modal abre no centro, como sempre.

## [5.383.0] — 2026-12-06

### Novidades

- **Combo:** `<mad-dbcombo-field>` ganha `parent-column` para mostrar listas em árvore, como um plano de contas: recuo por nível, conta pai que abre e fecha sem ser escolhida (ou escolhível com `parent-selectable`), busca com o caminho dos pais e carregamento por nível.

## [5.382.0] — 2026-12-04

### Novidades

- **Listagem (grid):** o título de cada nível do agrupamento aceita um transformer, como a coluna: `group-transform="GridTransformer::tipoRotulos"` mostra "Informática" no lugar do código "01". Vale na tela, no PDF, no Excel e no CSV, sempre como texto. Com vários níveis, use uma lista, um por nível: `:group-transform="['GridTransformer::tipoRotulos', '']"`.
- **Listagem (grid):** o grupo continua sendo o valor gravado: agrupar e ordenar não mudam, e dois códigos com o mesmo rótulo seguem em grupos separados. Com o "Texto do cabeçalho" (`group-mask`) preenchido, ele vence: o transformer só troca o valor do próprio campo dentro do texto. Valor vazio, ou transformer que não existe mais ou que dá erro, mostra o valor gravado.

## [5.381.2] — 2026-12-04

### Correções

- **App gerado:** com `MAD_DB_SHARED_CONNECTIONS=true`, o que se gravava por outra conexão (cache, trava, fila, log) no meio de uma transação ficava preso nela, e outro processo podia esperar até o banco cair ("no connection to the server"). Agora a transação vale só para a conexão que a abriu.

## [5.381.1] — 2026-12-04

### Correções

- **App gerado:** `php artisan optimize` e `php artisan view:cache` não param mais nas telas com `<x-page-header>`, como a de logs. As telas ficam preparadas do jeito que o app as abre.

## [5.381.0] — 2026-12-04

### Novidades

- **App gerado:** a Central de Comando ganha, em Operações, o card **Limpar caches**: faz o app ler de novo o `.env`, as rotas, os eventos e as telas sem um deploy. Só o administrador da Central usa, e as sessões e o cache de dados do app não mudam.

### Correções

- **App gerado:** limpar o cache das telas com gente usando o app (no deploy ou pelo card novo) não dá mais erro para quem está abrindo uma tela.
- **App gerado:** na Central de Comando, o texto dos botões principais volta a aparecer no tema escuro.

## [5.380.0] — 2026-12-04

### Novidades

- **App gerado:** com `APP_DEBUG=true`, a resposta de cada tela diz quantas consultas ela fez, quanto demoraram e quantas se repetiram. Veja na aba Timing do pedido, nas ferramentas do navegador.
- **App gerado:** novo `MadCache`, para o seu código guardar o que seria consultado de novo: no pedido, na sessão de quem está logado ou para todos. O valor é refeito quando alguém grava na tabela.
- **App gerado:** `php artisan mad:route:cache` guarda as rotas em cache, confere com as rotas reais e só ativa se forem idênticas. Qualquer diferença apaga o cache. Para desligar: `--clear`.
- **App gerado:** `MAD_DB_SHARED_CONNECTIONS=true` faz as conexões que são o mesmo banco (PostgreSQL, MySQL, MariaDB) usarem uma só. Desligada por padrão; leia o item em Atenção antes de ligar.

### Melhorias

- **App gerado:** abrir o app e trocar de tela faz bem menos consultas ao banco: as fixas de cada tela caíram de 10 para 4, e as do menu e do topo da página, de 24 para 4. Quanto mais longe o banco, maior o ganho. Republique o projeto para aplicar.
- **Layout:** abrir uma tela pelo endereço (F5, link, favorito) faz um pedido ao servidor em vez de dois: o conteúdo já vem com a página. Para voltar ao jeito antigo, `MAD_SHELL_EMBED_CONTENT=false`.
- **Layout:** tela que demora segundos para montar pode ficar de fora com `MAD_SHELL_EMBED_EXCEPT=NomeDaTela`, para o menu aparecer antes do conteúdo.
- **Chat:** abrir o app com muitas conversas não faz mais consultas por conversa e por mensagem.
- **Chat:** chat, correio e avisos dividem uma conexão ao vivo e pedem autorização dos canais de uma vez, em vez de um pedido por canal.

### Correções

- **Rotas:** `php artisan route:cache` e `optimize` deixavam telas de fora do cache, que davam 404. Agora guardam todas, com os endereços e as permissões dos formulários.
- **App gerado:** com `config:cache`, chaves de IA, Driver REST, certificado do MySQL e proxies definidos só no `.env` paravam de valer. Agora continuam valendo.
- **Menu:** app sem o menu de mensagens, de avisos ou a busca no topo não pede mais essas listas a cada página aberta.

### Atenção

- **App gerado:** preferência, unidade ou empresa alterada direto no banco, por fora do app, pode levar até 10 minutos para aparecer. Pelo app vale na hora.
- **Layout:** com o conteúdo vindo junto da página, uma tela lenta atrasa também o menu. Use `MAD_SHELL_EMBED_EXCEPT` nas telas que demoram.
- **App gerado:** com `MAD_DB_SHARED_CONNECTIONS` ligada, desfazer uma transação desfaz também o que foi gravado pelas outras conexões no meio dela, como log e notificação. O banco próprio de cada empresa nunca é dividido.
- **Rotas:** cache de rotas gerado por versão anterior é descartado sozinho. Para ter o ganho de volta, rode `php artisan mad:route:cache` ao publicar.

## [5.379.0] — 2026-12-04

### Novidades

- **Formulário:** `visible-when`, `required-when`, `disabled-when` e `readonly-when` leem também um campo do registro escolhido num combo. Exemplo: `visible-when="{tipodoc_id->modelo} == 3"` mostra o campo só quando o tipo escolhido tem modelo 3.
- **Formulário:** essas condições mudam ao escolher, trocar e limpar o combo, e o registro já salvo abre certo, sem o campo piscar. Sem escolha no combo, o campo do registro é vazio. Vale também na linha do `<mad-detail-form>`.

## [5.378.9] — 2026-12-04

### Correções

- **Dashboard:** em sistema com um banco de dados por empresa e o cache de gráficos ou de dashboard ligado, o cache agora é separado por empresa. Se é o seu caso, atualize o Mad Framework; nas telas não há nada a mudar. Nos outros sistemas nada muda.
- **Formulário:** a conta que usa um campo do registro escolhido no combo (`{combo->campo}`), as fórmulas em dias úteis e os prazos do workflow sempre usam os cadastros atuais da empresa e da unidade em uso. Interessa a quem tem um banco de dados por empresa, usa Octane ou faz essas contas na fila: basta atualizar o Mad Framework.
- **Workflow:** em sistema com um banco de dados por empresa, o vencimento do link enviado a uma pessoa externa agora aparece no histórico de cada empresa. Para receber esta correção, republique o projeto.

## [5.378.8] — 2026-12-04

### Melhorias

- **App gerado:** todas as telas respondem mais rápido. A cada pedido, o app relia todos os arquivos de telas, serviços e modelos do projeto; agora lê só os que mudaram. Quanto maior o projeto, maior o ganho. Republique o projeto para aplicar.

## [5.378.7] — 2026-12-04

### Correções

- **Listagem e dashboard:** nos filtros dos estilos Barra e Chips, o campo com Largura em percentual abria espremido no balão. Agora ocupa o balão inteiro, o intervalo de datas também. A largura gravada na tela não muda; em px, sem largura e nos outros estilos, tudo fica como estava.
- **Listagem e dashboard:** nesses balões, o calendário da data e do intervalo de datas cobria Cancelar e Aplicar e podia passar do fim da tela. Agora abre ao lado do balão e, no celular, vem junto com os botões.
- **Listagem e dashboard:** fechar o filtro de intervalo de datas sem aplicar, com só a primeira data escolhida, deixava a data final filtrando sozinha. Agora voltam as duas datas de antes.

## [5.378.6] — 2026-12-03

### Correções

- **Listagem:** nos filtros dos estilos Barra e Chips, abrir um filtro não punha o cursor no campo: era preciso clicar nele para digitar. Só o primeiro, com `autofocus`, às vezes pegava o cursor, e uma vez só. Agora texto, número e data abrem prontos para digitar, em toda abertura. Nas listas, é só digitar para abrir e procurar. No celular, o teclado só sobe sozinho nos campos de texto e número.
- **Listagem:** no estilo Barra, digitar num filtro que não é o primeiro e apertar Enter aplicava o filtro vazio, e o texto sumia. Agora o Enter aplica o que foi digitado.

## [5.378.5] — 2026-12-03

### Correções

- **Cortina e janela:** com "Confirmar antes de fechar com alterações", bastava abrir uma aba que mostra outra tela (`<mad-transporter>`), como uma listagem, e fechar para aparecer "Há alterações que não foram salvas", até no Visualizar. Agora abrir, paginar, buscar, filtrar, marcar linhas ou recarregar a listagem não conta como alteração; o que você digita continua protegido.
- **Formulário:** o mesmo vale para o aviso ao sair da página (`confirm-leave`), ao voltar no navegador e ao recarregar a aba.
- **Cortina e janela:** salvar um formulário mostrado dentro de outro apagava o aviso do que estava digitado no de fora. Agora cada um tem o seu aviso, e **Salvar e fechar** grava o formulário que foi alterado. Com os dois alterados, a opção não aparece: salve um de cada vez.

## [5.378.4] — 2026-12-03

### Correções

- **Perfil:** a foto que não chegava ao servidor (acima do limite de envio ou com o envio interrompido) não era gravada, e a tela dizia "Registro salvo". Agora o erro aparece no campo e nada é salvo.
- **Upload:** o mesmo vale para a tela que chama `$this->form->validate()` e grava o arquivo no próprio código: o Salvar para com o erro no campo, em vez de salvar sem o arquivo.
- **Comunicação:** a mensagem do chat saía sem o anexo quando ele não chegava ao servidor. Agora ela não é enviada, e o aviso diz o motivo.
- **Importação de dados:** o modelo de importação era salvo com o CSV antigo quando o novo não chegava ao servidor. Agora o erro aparece no campo.
- **Cobrança:** ao anexar a nota fiscal de uma fatura, o aviso pedia "PDF ou XML" mesmo quando o arquivo passava do limite de envio. Agora diz o motivo certo.

## [5.378.3] — 2026-12-03

### Correções

- **Permissões:** "Visível para" escondia a aba, seção, grade ou campo de quem era do grupo quando o grupo de permissão não tinha código no Studio. Agora quem é do grupo vê e grava; não precisa mexer nas telas já salvas.
- **Permissões:** no "Visível para", um grupo sem código cujo nome é igual ao código de outro grupo não vê mais os blocos do outro: vale o código exato.

## [5.378.2] — 2026-12-03

### Melhorias

- **Teste Online:** com o Licenciamento ligado, o Agente de IA abre e testa também as telas de módulo que a licença não inclui. Grupos, perfis e validade da licença continuam valendo, e o app publicado não muda (fórum #458).

## [5.378.1] — 2026-12-03

### Correções

- **Cobrança:** no cartão do Mercado Pago, o número de parcelas escolhido era ignorado e a cobrança saía sempre em 1x. Agora vai a quantidade escolhida, com a bandeira e o documento do titular (fórum #470).
- **Cobrança:** ao trocar de provedor de pagamento com assinaturas ativas, o app usava no provedor novo o cadastro e os cartões do antigo, e o pagamento falhava. Agora cada provedor usa só os seus; o cliente cadastra o cartão de novo (fórum #470).
- **Cobrança:** Minha conta › Pagamento mostra à parte os cartões do provedor anterior, só para remover.
- **Cobrança:** Pix ou boleto antigo pago depois de o cliente gerar outra cobrança, ou depois da troca de provedor, não era encontrado. Agora baixa a fatura; se ela já estava paga, vira crédito.
- **Cobrança:** o aviso do provedor que chegava depois de a tela confirmar o mesmo pagamento dava ao cliente um crédito no valor da fatura. Isso não acontece mais.

### Atenção

- **Cobrança:** confira em Assinaturas o número "Pagamentos a conciliar": pagamentos comuns podem ter gerado crédito indevido, e a atualização não desfaz os antigos.
- **Cobrança:** ao trocar de provedor, mantenha as credenciais e o webhook do antigo até os Pix e boletos dele vencerem.

## [5.378.0] — 2026-12-02

### Novidades

- **Tema:** o tema pode trocar partes da casca do app com código Blade próprio (topo, marca, ações do topo, menu do usuário, menu do sistema e painel do login) e preencher três encaixes vazios: fim do `<head>`, item extra no topo e barra de baixo no celular. App sem tema de casca não muda nada.
- **Tema:** o código da casca lê os dados da tela em `$shell` (app, usuário, unidade, menu já filtrado pela permissão, ações do topo e login) e usa `MadShell` para abrir o menu e as ações no celular e marcar o item ativo do menu.
- **Tema:** uma parte da casca que dá erro volta sozinha para a padrão, e o administrador vê um aviso com o link para abrir com a casca padrão. `?mad_shell=safe` no endereço faz o mesmo em qualquer tela.

### Melhorias

- **Layout:** o tema pode esconder uma ação do topo, como o chat, sem trocar a barra inteira, e escolher o que a faixa do logo mostra no celular: tudo, só a marca ou nada.

### Correções

- **Telas:** em servidor que mantém o processo no ar entre requisições (Octane, FrankenPHP em modo worker), um blade alterado no disco continuava saindo na versão antiga até reiniciar o servidor. Agora a tela alterada vale na requisição seguinte, sem reinício.
- **Teste Online:** abrir Administração › Preferências mostrava um erro de sintaxe no console do navegador, e a prévia do modelo de e-mail ficava em branco. Valia para qualquer tela cujo script guarde um documento HTML num texto (com `</body>`). Agora o script da tela roda inteiro.
- **App publicado:** logo depois de publicar o app ou de atualizar o framework, a primeira página aberta por duas pessoas ao mesmo tempo podia dar erro uma vez. Agora abre normalmente.
- **Mapa:** uma camada de `<mad-map-layer>` escrita fora de um `<mad-map>`, ou de uma tela que deu erro antes de montar o mapa, podia aparecer no mapa da próxima tela aberta. Agora ela é descartada ao fim da tela que a escreveu.

## [5.377.1] — 2026-12-02

### Correções

- **Listagem (grid):** numa listagem embutida com `<mad-transporter>` dentro de um formulário, clicar no funil da coluna ou em "Escolher colunas" salvava o registro e fechava a gaveta. Agora só age na listagem.
- **Listagem (grid):** Enter na busca, na célula em edição ou na barra de filtros da listagem, o botão Aplicar e o "Salvar visão" também não salvam mais o formulário em volta. O Salvar e o Enter nos campos do formulário continuam iguais.

## [5.377.0] — 2026-12-02

### Novidades

- **Formulário:** o "Preencher valor quando" pode preencher com um dado do usuário logado, como em `fill-value="session('userid')"`. Ao salvar, o valor gravado é sempre o da sessão de quem salvou (ou o que o registro já tinha), nunca o enviado pela tela. Vale também no `<mad-detail-form>`.

## [5.376.8] — 2026-12-01

### Correções

- **Menu:** quem não tinha Tela inicial e tinha uma tela de gaveta ou janela como primeira do menu ficava preso nela: ao fechar no X, no Esc ou no Cancelar, ela abria de novo. Agora a tela inicial é a primeira do menu que abre como página.
- **Layout:** a gaveta ou janela escolhida como Tela inicial do usuário ou do perfil, ao fechar, leva à página de boas-vindas em vez de abrir de novo.

## [5.376.7] — 2026-12-01

### Correções

- **Formulário:** um campo somente leitura ou desabilitado que a tela preenche sozinha (por exemplo, com `fill` de um combo) e que não é coluna da tabela fazia o Salvar avisar "Valor não gravado". Agora o aviso só aparece para campo em que o usuário digita.

## [5.376.6] — 2026-12-01

### Correções

- **Upload:** no campo de arquivo e no de vários arquivos, "Visualizar" de um PDF já gravado baixava o arquivo em vez de abrir a prévia na tela. Agora o PDF abre na janela de prévia; "Baixar" continua baixando.

## [5.376.5] — 2026-12-01

### Correções

- **App gerado:** em servidor que bloqueia a função `putenv` do PHP (padrão do aaPanel), `MAD_REST_DRIVER_ENABLED=true` no `.env` não ligava o Driver REST, e o Database Manager respondia "Driver REST desligado (HTTP 404)". Agora o driver liga. Depois de atualizar, rode `php artisan optimize:clear` no servidor.

## [5.376.4] — 2026-12-01

### Correções

- **Permissões:** uma tela de módulo fora do plano que também estava num grupo sem módulo dava acesso negado com a mensagem genérica. Agora o aviso diz que a tela é de um módulo fora do plano, e o diagnóstico do Teste Online aponta o módulo que falta na licença.

## [5.376.3] — 2026-12-01

### Correções

- **Detalhe:** numa coluna com transformador do projeto (como "Status ativo ou inativo") ou de mídia, a linha recém-adicionada ou editada no Detail Form mostrava o valor gravado ("A") em vez do transformado ("Ativo") até salvar e reabrir. Agora mostra o valor transformado logo ao adicionar ou editar.

## [5.376.2] — 2026-11-30

### Correções

- **App gerado:** na Central de Comando, **Vendor › Aplicar** em servidor com PHP-FPM instalava os pacotes em `public/`, fora do app, e nada mudava, sem erro. Agora instala no app, mostra a falha na tela e no log, e avisa o que sobrou em `public/` para apagar. Para receber, aplique o **Código Fonte** pela Central.

## [5.376.1] — 2026-11-28

### Correções

- **API REST:** criar ou editar pela API com um dado que o banco recusa (campo obrigatório vazio, valor repetido em campo único, código que não existe na tabela ligada, valor fora da regra ou do tipo da coluna) respondia `500 Server Error`. Agora responde `422`, com o campo e o que corrigir, como os erros de validação, por exemplo `"codigo": ["Esse codigo já está em uso."]`. Os outros erros seguem como antes.

## [5.376.0] — 2026-11-27

### Novidades

- **Listagem (grid):** na coluna com o transformador Miniatura, Avatar ou Galeria, o PDF abre numa janela na própria tela, com o botão Baixar, em vez de baixar direto. Imagens seguem iguais; outros tipos de arquivo continuam baixando.

## [5.375.0] — 2026-11-27

### Novidades

- **Formulário:** o "Preencher valor quando" e o campo calculado leem um campo do registro escolhido num combo com `{combo->campo}`, ex. `addMonths({data_vencimento}, {tipo_documento_id->vencimento_meses})`. Trocar o combo recalcula, também na linha do Detail Form, e o Salvar refaz a conta no servidor.

## [5.374.1] — 2026-11-27

### Correções

- **Listagem (grid):** a listagem aberta com um parâmetro (de um `<mad-transporter>`, de uma ação ou do link) agora filtra por ele com "Lembrar filtros" desligado. Antes, a regra de carregamento que usava o parâmetro só funcionava com a opção ligada, e a partir da segunda visita.

## [5.374.0] — 2026-11-27

### Novidades

- **Formulário:** contas com datas sem código no "Preencher valor quando" e no campo calculado: `addDays`/`subDays` e `addMonths`/`subMonths` (31/01 + 1 mês = 28/02 ou 29/02), `diffDays` (ex.: dias de atraso) e `diffBusinessDays` (dias úteis, com os feriados do app). O Salvar refaz a conta no servidor, com o mesmo resultado; data vazia não quebra.

## [5.373.0] — 2026-11-26

### Novidades

- **Detalhe:** a barra do botão Adicionar do `<mad-detail-form>` (modos janela e cortina) aceita título e cor de fundo: `toolbar-title="Extras do plano"` (ou `:toolbar-title="__('chave')"`, traduzível) e `toolbar-bg="#b3e0f2"`. O texto fica escuro ou claro conforme a cor, legível nos dois temas. Sem os atributos, nada muda.

## [5.372.0] — 2026-11-26

### Melhorias

- **Formulário:** botão com "Visível quando" que só lê dados do registro (campo de exibição ou coluna fora da tela) passa a ser decidido também no servidor: com a condição falsa, o botão não vai para a tela e a ação dele é recusada. Com campo editável na condição, o navegador continua decidindo na hora.

## [5.371.1] — 2026-11-26

### Correções

- **App gerado:** na Central de Comando, Operações › Database Manager confirmava o registro mesmo com o Driver REST desligado, e toda consulta no Studio voltava "HTTP 404". Agora não registra e mostra como ligar: `MAD_REST_DRIVER_ENABLED=true` no `.env` e `php artisan config:clear`. Para receber, aplique o Código Fonte pela Central.

## [5.371.0] — 2026-11-26

### Novidades

- **Formulário:** nova opção do projeto "Desligar sugestões do navegador nos formulários" (Propriedades do projeto → Layout, no Studio). Ligada, os formulários e os campos de digitação deixam de mostrar o que já foi digitado e o navegador não preenche endereço ou telefone sozinho. Campos de senha ficam como estão.

### Correções

- **Campos:** `autocomplete` escrito no campo era ignorado sem aviso. Agora vale em `<mad-input-field>`, `<mad-textarea-field>`, número, numérico, moeda, hora, spinner, leitor de código e seek, por exemplo `autocomplete="off"` ou `autocomplete="email"`.

## [5.370.3] — 2026-11-26

### Correções

- **Listagem (grid):** numa listagem cujo modelo grava em outra conexão de banco, ligar um Switch ou editar a célula, arrastar linhas e excluir podiam falhar com "database is locked" (a chave voltava) ou, em caso de erro, deixar a gravação pela metade. Agora tudo grava numa transação da conexão do próprio modelo.
- **Formulário:** botão ou campo com condição (Visível quando, Desabilitado quando, cálculo) que olha um campo de exibição lia sempre vazio, e o botão com "está vazio" nunca sumia. Agora a condição lê o valor do registro mostrado no campo.

## [5.370.2] — 2026-11-26

### Correções

- **Listagens:** a barra de filtros no estilo `toolbar` mostrava cada filtro como texto corrido ("Ambiente: Todos ▾"), e o texto de exemplo do campo parecia um valor já escolhido — ninguém percebia que dava para clicar. Agora cada filtro é uma caixa de campo, com o rótulo à esquerda, o texto de exemplo em cinza claro até você escolher algo e o filtro aplicado destacado. A seta só aparece onde há lista para escolher; data mostra o calendário. Vale também para a barra de filtros dos painéis.
- **Listagens:** com cinco ou mais filtros, a barra quebrava em duas linhas e deixava o "Limpar" sozinho na linha de baixo. Agora só os filtros descem de linha, e "Atualizar" e "Limpar" ficam juntos no fim da primeira. No celular, cada filtro ocupa a largura toda.

## [5.370.1] — 2026-11-26

### Correções

- **Calendário:** evento de dia inteiro aparecia no Mês e na Lista, mas não na Semana nem no Dia. Agora essas visões mostram a faixa "Todo o dia" no alto quando há evento de dia inteiro, com "Dia inteiro" ligado ou com início só com data.
- **Calendário:** com o campo de dia inteiro num switch S/N, o evento com "Dia inteiro" desligado (N) era tratado como dia inteiro. Agora N, n e "não" contam como desligado.

## [5.370.0] — 2026-11-26

### Correções

- **Campos:** `hint-icon` passa a valer em todos os campos com rótulo: numérico, CEP, CNPJ, senha, hora, período, rádio, switch, listas, buscas, arquivo, imagem, assinatura, editor HTML, mapa e os campos ligados ao banco. Antes a dica continuava embaixo do campo e o ⓘ não aparecia.
- **Campos:** a dica longa do ⓘ mantém as quebras de linha do texto, fica mais larga quando precisa e abre do lado da tela que tem espaço. Antes ela virava um bloco só e, perto do topo, cobria o rótulo e o próprio campo.

## [5.369.0] — 2026-11-26

### Melhorias

- **Cobrança:** a tela de pagamento ficou mais limpa e curta: Pix, cartão e boleto viram opções com ícone (dá para trocar com as setas do teclado) e o resumo do pedido fica fixo ao lado, com plano, ciclo, vencimento, quem processa o pagamento e um atalho para mudar de plano.
- **Cobrança:** quando falta o CPF ou CNPJ para gerar o Pix ou o boleto, a tela pede como um passo normal, com máscara no campo, Enter para enviar e o valor no botão ("Gerar Pix de R$ 59,00"). O Pix gerado mostra o QR, o código para copiar e o "aguardando pagamento" com a contagem do prazo.
- **Cobrança:** revisão, pagamento e confirmação usam a mesma moldura, sem o cartão branco de tela inteira; o "Voltar" do pagamento leva para Minha conta › Assinatura.

### Correções

- **Layout:** a trilha de passos com pontos (`<mad-steps variant="dots">`) agora passa pelo meio das bolinhas e vai do primeiro ao último passo; antes a barra preenchida corria abaixo delas e parecia quebrada.
- **Cobrança:** no cartão do Mercado Pago, os campos de número, validade e código de segurança tinham altura de caixa grande; agora têm a altura de um campo normal.

## [5.368.1] — 2026-11-26

### Novidades

- **MCP:** ação personalizada (`kind: custom`) aceita `transaction: false` no manifest. O método passa a rodar sem a transação aberta pelo MCP: quem já abre a própria transação e dispara um workflow depois de gravar não precisa mais esperar o MCP fechar a dele. Sem a opção, nada muda.
- **Chat IA:** a ferramenta do manifest MCP pode declarar `editable` com a lista dos argumentos que o usuário corrige no cartão de confirmação (por exemplo `"editable": ["quantidade", "observacao"]`; `[]` deixa o cartão só para conferir). O resto aparece só para leitura, inclusive no cartão que o assistente monta. Sem a chave, o cartão continua escolhendo sozinho como antes.
- **Chat IA:** nova opção `MAD_AI_HIDE_READ_TOOLS` (tabelas separadas por vírgula, ou `*` para todas) para não mandar ao assistente as ferramentas de leitura (`list_`/`read_`) que só servem para liberar a tabela na consulta livre. A tabela continua consultável e cada pergunta gasta bem menos tokens em sistemas com muitas tabelas.
- **Chat IA:** nova opção `MAD_AI_SQL_EXCLUDED_TABLES` para tirar tabelas da consulta livre do assistente mesmo quando o perfil tem a ferramenta de leitura delas, que continua valendo. Com `MAD_AI_HIDE_READ_TOOLS`, dá para liberar a consulta sem expor a ferramenta, e o contrário.
- **Chat IA:** a consulta livre do assistente (respostas, widgets e painéis) pode seguir um filtro de linhas do próprio sistema: indique em `MAD_MCP_ROW_FILTER_HOOK` uma classe com `filtros($tabela, $userId)` que devolve `[[coluna, 'in', ids]]`, e cada usuário só consulta as linhas que esse filtro libera (por exemplo, o gestor só vê os projetos dele). Se o filtro falhar, a tabela fica fora da consulta em vez de aparecer inteira.
- **Cotas de IA:** novo escopo "Global (soma de todos)" em IA › Cotas: um teto para o consumo somado de todos os usuários no dia, no mês ou no total. Vale no Chat IA e na Central de Comando ao lado das cotas por usuário; estourado com "Bloquear", o chat avisa que o limite do sistema foi atingido, sem mostrar o consumo dos outros. Com o contexto vazio, a regra soma o uso de todos os contextos.
- **Chat IA e MCP:** em sistemas com várias unidades, o assistente pode consultar todas as unidades do usuário, e não só a que está ativa: ligue `MAD_MCP_UNIT_SCOPE=all`. O que ele cadastra continua indo para a unidade ativa. Sem a opção, nada muda.
- **IA:** nova configuração `MAD_AI_QUOTA_CACHE_READ_WEIGHT` para a cota de uso de IA (tela Cotas) contar o token reaproveitado do cache pelo preço dele. Com `0.1`, a parte da conversa que o modelo já tinha lido pesa 10% na cota, como no custo. Sem configurar, nada muda.
- **IA:** nova configuração `MAD_AI_TOOL_INVENTORY` para o Chat IA gastar menos por pergunta: com `names`, a lista das ações de dados no prompt traz só o nome e a marca de escrita, sem repetir a descrição que o modelo já recebe; com `off`, a lista sai. Sem configurar, nada muda.
- **Menu:** o contador do módulo (no rail e no menu superior) pode deixar de fora uma tela que é parte de outra: com "Pendentes" 73 e "Urgentes" 4, o módulo mostra 73, não 77. O provedor do menu responde `sums()` com `false` para a tela (ou `MadMenu::using(sums: …)`); a tela continua com o número dela, e a conta se refaz igual quando o contador muda sem recarregar. Sem isso, o módulo soma tudo como antes.
- **Telas:** `@jsfile('resources/js/arquivo.js')` carrega um JavaScript do projeto na tela, como o `@css` faz com o CSS. Ele roda também quando a tela abre em cortina lateral ou modal, a cada abertura.
- **Casca do app:** arquivos `.css` e `.js` em `public/app/custom/global/` passam a valer em todas as telas do app, sem incluir nada em cada tela.
- **Permissões:** ação de leitura (prévia, ver, contagens) pode seguir o Visualizar do perfil com `#[MadPermission('Prévia', inherit: 'view')]`. Antes, um botão novo numa tela que o perfil já tinha com ações marcadas respondia "Sem permissão" para todo mundo até alguém marcar a ação no perfil. Agora quem pode ver a tela usa a ação, ela já aparece marcada em Perfis e Grupos para quem tem Visualizar, e o perfil que desmarcar continua sem ela. Ações sem `inherit` seguem como antes.
- **Listagens:** a barra de seleção diz quantas linhas marcadas estão fora da página ("1 fora desta página", ao lado do contador), e o aviso da ação em lote também; sem `confirm=`, a ação pergunta antes de rodar quando há marcada fora da página.
- **Listagens:** o `confirm` de `<mad-bulk-action>` aceita `:items`, com os nomes das linhas que vão ser processadas (até 10 e "e mais N"). O nome vem da primeira coluna visível ou de `confirm-label="{campo}"`.
- **Listagens:** a tela pode segurar a atualização automática com regra própria: `@mad-grid-refresh` + `preventDefault()` pula o ciclo.

### Correções

- **Copilot IA:** em app com banco Postgres, emitir o token do chat ou do MCP, ou registrar um acesso pelo MCP, dentro de uma transação já aberta (num teste, ou numa ação que abriu a sua) travava a transação inteira e nada mais era gravado até desfazer. Agora os dois passam sem afetar a transação.
- **Chat IA:** às vezes a resposta parava no meio da frase e terminava com um pedaço cru, como `|Próximos passos]]}`, que ficava gravado na conversa e os próximos passos não apareciam. Esse pedaço não chega mais à tela nem ao histórico; o chat pede os próximos passos de novo e, se não vierem, avisa "Não consegui terminar a resposta. Pergunte de novo."
- **Chat IA:** às vezes uma resposta em português saía com uma palavra em chinês no meio da frase. O assistente agora recebe a regra de responder no idioma do usuário sem trocar de alfabeto, e o trecho em chinês, japonês ou coreano sai da resposta antes de aparecer e de ficar gravado na conversa. Quem pergunta nesses idiomas continua recebendo a resposta neles.
- **Menu:** com contador no menu, a trilha do topo dos temas Notch e ERP grudava o número no nome da tela ("A receber93"), também na dica e no grupo do submenu. Agora a trilha mostra só o nome, inclusive quando o contador muda sem recarregar a página.
- **Formulário:** um campo escrito em HTML dentro do `<mad-form>`, com `name` e sem `mad:model` (ex.: `<input type="hidden" name="itens_json">` de uma tabela própria), ficava de fora do Salvar sem aviso nenhum, e a tela respondia "Nada mudou.". Agora o console do navegador e o log do sistema dizem qual campo não foi enviado e como ligá-lo: `<input type="hidden" name="itens_json" mad:model="itens_json">`.
- **Listagem:** numa listagem que monta as linhas com `sourceQuery()` (join, união, agrupamento), o filtro do `onSearch` que citava a tabela (`pedido.status`) abria a tela com erro de banco, também ao abrir por um link com o filtro. Agora o filtro vale sobre a coluna que a consulta devolve. Quando a consulta não devolve a coluna, a listagem abre vazia com o aviso de filtro e o log diz quais colunas existem.
- **Listagem:** uma ação da tela que só devolve um pedaço de HTML, um script ou um aviso (prévia, contagem, painel ao lado) redesenhava a listagem inteira: o balão do filtro aberto fechava e o cursor saía do campo, mesmo com o texto ainda sem aplicar. Agora a listagem só é redesenhada quando a ação muda algo dela (filtro, página, dados gravados, propriedades da tela); a ação de fundo deixa o balão e o foco como estavam.
- **Listagem:** no celular, os cartões da `<mad-grid>` ficavam mais largos que a tela quando o título tinha uma palavra longa sem espaço (nome de arquivo, código, e-mail) ou vinha com dois selos, e selos e botões sumiam pela direita; um selo de texto longo saía do cartão também no computador. Agora o cartão cabe na tela, o título quebra a palavra, os selos descem de linha e o selo longo quebra dentro dele. No computador os cartões ficam como antes.
- **Filtros:** fechar o balão de um filtro sem Aplicar (Cancelar, ×, Esc ou clique fora) agora devolve o valor que o campo tinha. Antes o texto ficava no campo e, na próxima ação da tela, a listagem passava a filtrar por ele sem você ter aplicado.
- **Listagens:** `@canAccess(...)`, `@if`, `@elseif`, `@else` e `@unless` em volta de um `<mad-bulk-action>` não faziam efeito: o botão continuava na barra de seleção para quem não devia vê-lo. Agora a ação some da barra quando a condição é falsa, também com condições uma dentro da outra.
- **Listagens:** numa listagem com atualização automática e seleção, clicar na caixinha de marcar parava a atualização sem aviso, e ela seguia parada depois de desmarcar até a pessoa clicar em outro lugar. Agora a caixinha não segura nada: com linha marcada a atualização espera e a barra de seleção mostra "Atualização automática pausada" com o botão "Atualizar agora"; ao desmarcar tudo, a lista se atualiza na hora.
- **Listagens e quadros:** com atualização automática, o Confirmar de um aviso que ficou aberto até o próximo ciclo não fazia nada, e marcar uma linha bem na hora da atualização desmarcava a linha. Agora a lista e o quadro esperam enquanto houver aviso, cortina ou janela aberta por cima, linha marcada, campo ou filtro de coluna em uso, e se atualizam assim que isso acaba.
- **Listagens no celular:** a faixa "Atualização automática pausada" cabe na tela; o botão "Atualizar agora" ficava cortado ou fora da tela em telas estreitas.

### Atenção

- **Listagens:** uma ação que só devolve `html()`, `script()` ou um aviso, sem mudar filtro, página, ordenação, seleção, propriedades da tela ou dados, não redesenha mais a listagem. Se a sua ação contava com esse redesenho (por exemplo, grava por uma conexão própria, fora do Laravel), chame `$this->forceFullRender()` nela.
- **Listagens:** numa listagem com `<mad-grid selectable>` e ação em lote, a marcação agora zera quando você busca, filtra, ordena, muda a quantidade por página ou reabre a tela, e a ação só recebe as linhas que a listagem ainda mostra. Antes, uma linha marcada e depois escondida pela busca continuava indo para a ação sem ninguém ver. Para manter a marcação entre buscas e filtros, como era, escreva `keep-selection` no `<mad-grid>`.

## [5.359.0] — 2026-11-26

### Novidades

- **Detalhe:** a grade do `<mad-detail-form>` ganha os **Destaques** da listagem: `<mad-row-highlights>` pinta a linha ou só uma célula conforme o valor do item, com as mesmas regras (`when-*`, `display-condition`, tom ou cor). A cor muda na hora ao adicionar ou editar o item, e a condição aceita os campos calculados do model.

## [5.358.3] — 2026-11-26

### Correções

- **Campos:** em telas com a área de conteúdo rolando por dentro (como o layout ERP), clicar num botão de opção ou numa caixa de seleção rolava a página inteira até o fim, e era preciso rolar de volta. Agora a página fica onde está. Vale também para o "marcar todos" do checklist e para os campos de imagem e assinatura.

## [5.358.2] — 2026-11-26

### Correções

- **Listagem (grid):** o total de uma coluna com transformador que calcula o valor a partir da linha (por exemplo, `field="id"` que conta os produtos devolvidos) mostrava 0 com as linhas mostrando 3 e 0. Agora o rodapé soma o que as células mostram: a página, com o aviso "nesta página" quando há mais páginas; tudo, quando a tela ou a exportação têm todas as linhas. Moeda, número e formatadores seguem como antes.

## [5.358.1] — 2026-11-25

### Correções

- **Campos:** no modo leitura (Visualizar da listagem, `<mad-form read>`), o mapa deixava buscar endereço, mover o pino e limpar a posição, e o editor HTML abria editável. Agora o mapa só mostra a posição e o editor mostra o texto formatado; vazio aparece como "—".
- **Campos:** no modo leitura, busca, pesquisa (também a do banco), busca única e múltipla, checklist, scanner, ícone e lista ordenável não respondem mais a clique nem ao Tab; somem os botões de limpar, pesquisar, câmera, arrastar e marcar todos.

## [5.358.0] — 2026-11-25

### Novidades

- **Campos:** nova opção **Esconder o formato quando vazio** nos campos de data e de data e hora (`hide-empty-format`), também no Detail Form. Marcada, o campo vazio fica em branco, sem o `dd/mm/aaaa`; o formato aparece ao clicar e ao digitar. Sem a opção, nada muda (fórum #421).
## [5.357.5] — 2026-11-25

### Correções

- **App gerado:** em **Documentos**, o filtro **Recentes** dava erro 500 no MySQL e no PostgreSQL (no SQLite, podia deixar de fora o documento aberto por último). Agora mostra os 20 últimos documentos que o usuário abriu, só da empresa e da unidade atuais (fórum #418).

### Atenção

- **App gerado:** a correção está na tela **Documentos** do app, que o **Atualizar framework** não altera. App já publicado recebe pela Central de Comando › **Código Fonte** ou publicando o projeto de novo.

## [5.357.4] — 2026-11-25

### Correções

- **Listagem (grid):** duas colunas com a mesma **Fórmula** (uma sem Campo e outra com Campo) dividiam o total do rodapé: a que não somava também mostrava o total. Agora cada coluna tem o próprio valor e o próprio total (fórum #417).

## [5.357.3] — 2026-11-25

### Correções

- **Listagem (grid):** coluna com **Fórmula** sem **Campo** derrubava a página, e com um campo da tabela no **Campo** mostrava o valor desse campo em vez do resultado. Agora a coluna calculada pode ficar sem Campo e mostra o resultado da fórmula na tela, na exportação, na ordenação e no total, sem mexer na coluna do campo (fórum #417).

## [5.357.2] — 2026-11-25

### Melhorias

- **Permissões:** com o Licenciamento desligado, o grupo **Administração › SaaS** (Planos, Módulos, Assinaturas, Extras e Cobrança) sai do menu, e abrir essas telas pelo endereço dá acesso negado. Com o Licenciamento ligado, nada muda (fórum #413).

## [5.357.1] — 2026-11-25

### Correções

- **Listagem (grid):** coluna com moeda (`money="R$"`) e o Transformador "Real (1.234,56)" voltou a mostrar o símbolo ("R$ 309,24"), também na listagem e no total do Detail Form. Desde a 5.356.1 o símbolo sumia. Sem `money`, o Transformador "Real" continua mostrando só o número (fórum #409).

## [5.357.0] — 2026-11-25

### Novidades

- **Detalhe:** a coluna do Detail Form aceita `hide-below`, como a da listagem: a coluna some em telas mais estreitas que a largura escolhida (no Studio, "Ocultar em telas menores que"). O valor continua sendo salvo.

### Correções

- **Detalhe:** no celular, com o tema ERP, a listagem do Detail Form mostrava as linhas vazias, só com o lápis e a lixeira. Agora as colunas aparecem, com rolagem lateral, nas linhas carregadas, novas e editadas (fórum #409).

## [5.356.2] — 2026-11-25

### Correções

- **Listagem (grid):** ao abrir uma listagem pelo menu lateral, o menu ⋮ da linha (Editar, Excluir…) aparecia só com o texto, sem os ícones, até a grade ser redesenhada (busca, filtro, troca de página ou F5). Agora os ícones aparecem desde a primeira abertura (fórum #410).

## [5.356.1] — 2026-11-24

### Correções

- **Listagem (grid):** o Alinhamento e o Transformador escolhidos para a coluna no Studio passam a valer na tela, também na listagem do Detail Form. Antes, numa coluna numérica, "Centro" saía à direita e "Inteiro"/"Percentual" saíam com duas casas (10,00 em vez de 10; 55,00 em vez de 55,0%). Para aplicar, atualize o framework; não precisa salvar a tela de novo.

## [5.356.0] — 2026-11-24

### Novidades

- **Fluxos de aprovação:** o app pode deixar outras pessoas decidirem uma pendência no lugar de quem foi designado, por exemplo a liderança aprovando no lugar do responsável. Basta indicar em `MAD_WF_ACTOR_AUTHORIZER` a classe que diz quem pode decidir cada passo. A decisão fica no histórico do fluxo como tomada "no lugar de" quem foi designado ou do perfil do passo, e quem foi designado recebe um aviso. A fila de cada um continua só com as próprias pendências, e quem já decide pelo perfil, pela atribuição ou como substituto continua decidindo como antes. Sem a variável, nada muda.
- **Botão:** `<mad-btn mad:click="…" validate>` confere os campos obrigatórios do formulário (inclusive os de `required-when`) antes de enviar, como o Salvar: com algum vazio, o clique não vai ao servidor e os campos ficam marcados. Sem `validate`, o botão segue enviando como sempre (bom para "Guardar rascunho").
- **Formulário:** o resumo do erro de validação ("Corrija os 2 campos:" e a lista) agora fica numa faixa fixa no topo do formulário, com um link para cada campo, e some quando o último erro é corrigido. Antes ele aparecia num aviso que sumia sozinho. **Mudou o padrão:** o resumo não sai mais em aviso flutuante; o aviso só aparece quando o campo com erro não tem onde mostrar a mensagem.
- **Seleção com busca:** o campo fechado agora recebe o cursor pelo Tab e quando um erro de validação leva até ele. Com o cursor nele, Enter, as setas ou uma letra abrem a busca, e a letra digitada já entra na caixa.

### Atenção

- **Formulário:** o resumo do erro de validação saiu do aviso flutuante e virou uma faixa fixa no topo do formulário, em todas as telas. Teste automatizado do app que esperava o aviso com "Corrija…" precisa procurar a faixa no formulário.

## [5.353.0] — 2026-11-24

### Novidades

- **PDF:** o `{LOGO}` do cabeçalho do PDF da listagem passa a sair com a logo do sistema (a mesma de `<mad-doc-image src="app:logo">`) quando as propriedades do PDF não têm uma logo. Antes o cabeçalho saía sem logo.
- **PDF:** o app pode fornecer a logo dos PDFs por `config('mad.pdf.logo_resolver')`, que vale antes de qualquer outra para o `{LOGO}` e o `{LOGO_SMALL}` da listagem e para o `app:logo` dos documentos, e os dois saem com a mesma logo. Serve, por exemplo, para a logo trocada numa tela de Configurações valer em todos os PDFs sem nova versão do app.
- **Comentários:** com `editor="rich"`, o `<mad-comments>` troca a caixa de texto por um editor com negrito, itálico, sublinhado e listas (os botões vêm de `toolbar`). A imagem colada ou arrastada vai para o servidor com `upload-url`, `upload-accept` e `upload-max-mb`, como no Editor HTML. O comentário aparece formatado e sem `<script>`, atributos de evento ou links `javascript:`: o framework limpa o HTML ao gravar e de novo ao exibir, inclusive o que entrou na tabela por fora da tela. A limpeza do próprio app entra por `sanitize` (`Classe::metodo` ou um método da tela) ou pelo `saving` do Model do comentário. Comentário antigo em texto simples continua com as quebras de linha. Sem a prop, nada muda.
- **Erro técnico:** quando uma ação falha por um erro que o sistema não sabe explicar, a mensagem ao usuário passa a terminar com um código curto, como "Código para o suporte: E-7K2Q9", e aparece num diálogo que fica na tela até o usuário fechar, não mais num aviso que some sozinho. O mesmo código vai para o log junto com o erro, o usuário, a tela e a hora, e o suporte acha a ocorrência certa. Vale também para o erro que escapa de uma ação, que antes dizia "Erro interno no servidor. Consulte o log da aplicação.", e para a tela de erro, que passa a mostrar o código nesse formato. Recusa que o próprio usuário resolve (valor repetido, campo obrigatório, registro em uso) continua como antes, sem código.
- **Logs:** a tela Laravel Log ganhou busca: o código lido no diálogo de erro, ou qualquer texto, é procurado em todos os arquivos de log, inclusive os de dias anteriores.
- **Cortina lateral e modal:** a tela pode dizer para onde voltar quando foi aberta pelo endereço, com `protected static ?string $returnTo = 'ClienteList';`.
- **Ações da listagem, do quadro e do formulário:** uma ação pode ficar cinza explicando por quê, em vez de sumir: na linha da listagem (`<mad-act>`, `<mad-nav>`, `<mad-del>`), na linha do `<mad-detail-form>` (`<mad-act>`), no cartão do `<mad-kanban>` e no botão do formulário ou da ficha (`<mad-btn>`, como o Excluir). Use `deny-condition="Classe::metodo"`: o método recebe a linha (no botão do formulário, o registro aberto) e devolve o motivo ("Etapa travada pelo financeiro") ou `null`. Com motivo, a ação continua no lugar, esmaecida; passar o mouse, focar ou tocar mostra o motivo, e o clique não executa.

### Melhorias

- **Confirmação:** toda pergunta de confirmação abre com o foco no **Cancelar**: a do `confirm` do `<mad-btn>`, a de `madConfirm()`, o popover, a de remover linha e a que a tela monta com `MadMessage::confirm()`. Um Enter logo depois do clique cancela, em vez de confirmar a ação. Na ação destrutiva (`variant="danger"`), o Confirmar sai vermelho e afastado do Cancelar, agora também no botão com `mad:click`.
- **Confirmação:** duas props novas no `<mad-btn>`: `confirm-variant="danger"` deixa o Confirmar vermelho num botão de outra cor, e `confirm-focus="confirm"` abre a pergunta com o foco no Confirmar, para os casos em que confirmar é o normal. Em JavaScript: `madConfirm('…', { focus: 'confirm' })`.
- **Formulário:** na cortina lateral ou no modal com `$confirmDiscard` (ou `confirm-close`), a pergunta de descarte ganhou a opção **Salvar e fechar**: salva como o botão Salvar e fecha; com erro de validação, a cortina fica aberta com os campos marcados. Ela aparece quando a cortina tem um formulário com o botão Salvar disponível. O foco abre em "Continuar editando", e Esc ou Enter nela continuam editando.
- **Formulário:** com a cortina lateral ou o modal alterado, o voltar do navegador agora pergunta antes de sair: "Continuar editando" mantém a tela e o endereço, e "Descartar" fecha e volta. Recarregar ou fechar a aba mostra o aviso do navegador.
- **Excluir com lixeira:** ao mandar para a lixeira um registro cujas filhas também têm lixeira (uma entrega e suas atividades), a confirmação agora diz o que vai junto, com a quantidade ("Vai junto para a lixeira: Atividades (3 registros) e Anexos (2 registros)."), sem contar as que já estavam na lixeira, e "Excluir tudo" manda as filhas para a lixeira junto. Vale para o Excluir da linha e para o Excluir em lote da listagem. Restaurar o registro traz de volta as filhas que foram junto com ele; as que já estavam na lixeira antes continuam lá. "Não dá para desfazer" agora só aparece quando a exclusão é de verdade. Filhas sem lixeira continuam onde estão.

### Correções

- **Botões e ações:** um `<mad-btn>` (ou outra tag `<mad-*>`) com `:attrs` calculado perdia o `mad:click`, o `navigate`, os atalhos de cortina e as condições `*-when` da mesma tag: o botão aparecia, mas o clique não fazia nada. Agora os atributos de `:attrs` e os da tag valem juntos. O `navigate` também deixou de apagar o `attrs` escrito na mesma tag (e vice-versa).
- **Comentários e anexos:** o `<mad-html-editor-field>` dentro do formulário de um `<mad-db-blocks>` gravava o conteúdo como chegava do navegador. Agora o HTML é limpo antes de gravar, como no formulário da tela.
- **Cortina lateral e modal:** aberta pelo endereço (link de e-mail, favorito, F5), a tela ficava vazia depois de salvar ou de fechar no X, no Esc ou no Cancelar. Agora o app volta para a tela de onde a pessoa veio. Se ela abriu direto, vai para a listagem do formulário (de `ClienteForm` para `ClienteList`) ou para a tela inicial. A volta não recarrega a página e o aviso do salvar continua visível.
- **Diálogos:** depois de "Continuar editando", do Cancelar ou do OK de um aviso, o foco ia para o início da página em vez de voltar ao campo que estava sendo editado. Agora ele volta para o campo. O aviso que só tem o botão OK abre com o foco nele, e o Enter fecha.
- **Abas:** com as abas ligadas, abrir pelo menu ou por um link uma tela em cortina lateral ou modal apagava o conteúdo de todas as abas, e ao fechar a tela ficava em branco. Agora a cortina abre por cima da aba atual, e as abas ficam como estavam. Abrir essa tela pelo endereço também não apaga mais as abas restauradas.
- **Foco:** depois de cancelar uma confirmação em balão, fechar o aviso de erro de uma ação ou confirmar uma ação que roda no servidor, o cursor se perdia na página. Agora ele volta ao botão que você usou.

### Atenção

- **Confirmação:** o foco inicial de toda pergunta de confirmação passou para o **Cancelar**, inclusive nas telas que já existem. Onde confirmar é o normal, use `confirm-focus="confirm"` no `<mad-btn>` ou `madConfirm('…', { focus: 'confirm' })`.
- **PDF:** o PDF da listagem com `{LOGO}` no cabeçalho e sem logo no `pdf-export.json` passa a imprimir a logo do sistema. Para continuar sem logo, tire o `{LOGO}` do cabeçalho.
- **Erro técnico:** o erro que o sistema não sabe explicar agora aparece num diálogo, com o código para o suporte, em vez do aviso que some sozinho. Teste automatizado do app que esperava o aviso ou comparava a frase exata precisa aceitar o diálogo e o código.
- **Excluir com lixeira:** excluir pela listagem, com "Excluir tudo", um registro que tem lixeira leva junto para a lixeira as filhas que também têm lixeira e seriam apagadas em cascata. Restaurar o registro traz essas filhas de volta.
- **Editor HTML em blocos:** o `<mad-html-editor-field>` dentro de um `<mad-db-blocks>` passa a limpar o HTML ao gravar, como no formulário da tela: iframe e vídeo incorporado deixam de ser gravados ali.

## [5.344.1] — 2026-11-24

### Correções

- **App gerado:** uma tela publicada depois de um pacote completo podia continuar aparecendo na versão antiga no servidor (pacote extraído com a hora adiantada). Agora a tela nova sempre vale.
- **App gerado:** `php artisan view:clear` e `optimize:clear` agora limpam também o cache das telas `<mad-*>`, inclusive o de versões antigas do framework. Antes era preciso apagar `storage/framework/mad-blade` à mão.

## [5.344.0] — 2026-11-24

### Novidades

- **App gerado:** migration que apaga tabela ou coluna, ou troca o tipo perdendo dado, só roda com confirmação. Em **Central de Comando › Migrations**, **Migrar pendentes** mostra o que será apagado, com as linhas de hoje, e só apaga com **Apagar e migrar**; sem confirmar, só o que não apaga é aplicado.
- **App gerado:** `php artisan migrate --allow-destructive` aplica também os passos que apagam dado e confirma os que ficaram pendentes. Sem a opção, eles não rodam e o comando avisa.

### Atenção

- **App gerado:** para ter a confirmação na Central de Comando, atualize o framework e aplique o **Código Fonte** pela própria Central. Até lá, a migration que apaga dado fica pendente e não roda.

## [5.343.4] — 2026-11-24

### Correções

- **Listagem (grid):** a largura definida na coluna era ignorada quando as colunas não cabiam na tela, e a coluna saía estreita e cortada. Agora ela fica com a largura pedida e a listagem rola na horizontal.
- **Listagem (grid):** ao esconder colunas em **Colunas visíveis**, o telefone podia ocupar quase metade da tabela enquanto o celular saía cortado. Agora telefone e outros valores curtos saem inteiros e a sobra fica com o texto principal.

## [5.343.3] — 2026-11-24

### Correções

- **Detalhe:** um campo da tela com máscara e "Remover máscara ao salvar" perdia a máscara quando um Detail Form da mesma tela tinha um campo de mesmo nome (ex.: o "Celular" da pessoa e o "Celular" do contato). O Salvar recusava com "não pode ter mais que 11 caracteres". Agora cada um mantém a sua configuração.

## [5.343.2] — 2026-11-24

### Melhorias

- **Central de Comando:** a aba **Código Fonte** avisa "Há tabelas novas para criar" quando o MadBuilder tem mudança no banco ainda não aplicada no app, antes e depois de aplicar o código. O botão **Abrir Migrations** consulta o MadBuilder e leva a **Migrar pendentes**. Para receber, aplique o Código Fonte pela própria Central.

### Correções

- **Central de Comando:** em **Migrations › Ver alterações**, a tabela alterada aparecia sem o nome. Agora mostra o nome da tabela.

## [5.343.1] — 2026-11-24

### Correções

- **Formulário:** "Validar documento" não recusa mais o Salvar por causa de um CPF ou CNPJ escondido pela condição de exibição do próprio campo (ex.: o CPF some quando o tipo de pessoa é Jurídica). Com o campo à vista, o documento continua conferido.
- **Campos:** a máscara não corta mais um valor gravado que não cabe nela (ex.: um CNPJ de 14 dígitos guardado na coluna de um campo de CPF). Ele aparece como está e o Salvar grava igual; antes o registro perdia os últimos dígitos. Campo escondido pela condição de exibição devolve o valor gravado sem reformatar.

## [5.343.0] — 2026-11-24

### Novidades

- **Layout:** nova opção **Posição dos avisos** (no alto ou embaixo; à esquerda, no centro ou à direita), em Sistema › Preferências › Navegação e nas Propriedades do projeto no Studio. Vale para todos os avisos, inclusive o do Salvar com a lista de campos. Aviso com posição definida no código mantém a dele. Sem a opção, nada muda.

## [5.342.1] — 2026-11-24

### Melhorias

- **Formulário:** com dois ou mais campos com erro, o aviso do Salvar lista cada campo com a mensagem dele. Clicar num item (ou Tab e Enter) abre a aba do campo, rola até ele e põe o cursor. Com muitos erros, mostra os cinco primeiros e "e mais N".

### Correções

- **Formulário:** em telas de componente, o Salvar recusado mostrava só "Corrija os erros antes de continuar.", sem dizer o campo. Agora o aviso nomeia o campo, abre a aba dele — também aba dentro de aba — e põe o cursor nele.
- **Formulário:** campo com erro que não está à vista (escondido por condição ou numa aba escondida) agora aparece pelo nome no aviso do Salvar.
- **Formulário:** com o nome do usuário nas mensagens, o aviso saía "Luciano, O campo Nome é obrigatório."; agora sai "Luciano, o campo Nome é obrigatório.".

## [5.342.0] — 2026-11-24

### Novidades

- **Editor HTML:** com `upload-url`, a imagem colada (Ctrl+V) ou arrastada para o `<mad-html-editor-field>` é enviada ao endereço do app e o texto guarda só o link, sem a imagem inteira dentro do campo. `upload-accept` e `upload-max-mb` conferem tipo e tamanho antes do envio e avisam quando a imagem não serve.
- **Editor HTML:** `paste="clean"` faz o texto colado do Word, do Google Docs ou de um e-mail chegar só com negrito, itálico, sublinhado, parágrafos e listas, sem fonte, cor e estilo de fora. Para o que as props não cobrem, `:options` passa opções extras ao editor. Sem as props novas, nada muda.
- **Formulário:** um formulário em página cheia pode avisar antes de sair com alteração não salva. Ligue com `confirm-leave` no `<mad-form>`, com `protected static bool $confirmLeave = true;` na tela ou com `MAD_CONFIRM_LEAVE=true` para todo `<mad-form>` com `submit` do app. Com algo alterado, o menu, os links, os botões `navigate` e o voltar do navegador mostram a mesma pergunta da cortina lateral ("Descartar" ou "Continuar editando"; no voltar, a URL fica onde estava), e fechar ou recarregar a aba mostra o aviso do navegador. Depois de salvar não pergunta, nem na ida para outra tela que o próprio salvar faz. Sem a opção, nada muda.
- **Arquivos:** com `compress`, o `<mad-multi-file-field>` e o `<mad-file-field>` reduzem a foto no navegador antes do envio. A foto de 6 MB da câmera do celular chega ao servidor com o lado maior em 1600 px, menos de 1 MB e na orientação certa, e cabe no limite de tamanho do campo. `max-dimension` e `quality` ajustam o tamanho e a qualidade. PDF, GIF e PNG com transparência vão como vieram. A foto reduzida não leva a data nem a localização gravadas pela câmera. Sem `compress`, nada muda.
- **Exportação da grade:** com `<mad-grid export-meta>` a planilha do Excel sai com o título da tela, a data e a hora de geração com quem gerou, os filtros aplicados (inclusive a busca rápida) e a ordenação acima da tabela, com o cabeçalho congelado e com filtro; no PDF a busca rápida passa a aparecer junto dos filtros. O CSV só ganha essas linhas quando pedido (`export-meta="all"` ou `export-meta="xlsx,csv"`), para não atrapalhar quem importa o arquivo em outro sistema. Para ligar em todas as telas do app, use `MAD_EXPORT_META_XLSX`, `MAD_EXPORT_META_CSV` e `MAD_EXPORT_META_PDF` no `.env`. Sem a opção, os arquivos saem como antes.
- **Dashboards:** o `<mad-dashboard-tabs>` pode ser a casca de telas que já existem, com uma barra de filtros só. Com `embed="body"`, cada aba mostra só o conteúdo da tela, sem título, sem os botões do cabeçalho e sem a barra de filtros dela (`embed="row"` mantém os botões). Com `forward-query`, a aba recebe os filtros que estão no endereço da página, e trocar de aba não os perde. O evento `mad-dashboard-tabs:reload` recarrega a aba aberta quando a casca muda os filtros, sem trocar de aba. `storage-key` escolhe onde fica guardada a última aba aberta, por exemplo uma por usuário. O `<mad-transporter header="body">` também mostra só o conteúdo. Sem essas props, nada muda.

### Correções

- **Filtros:** quando o `onSearch` da tela dava erro, a listagem, o kanban e o calendário mostravam todos os registros, sem o filtro da tela — e a exportação levava tudo junto. Agora nenhum registro aparece, a tela avisa que não foi possível aplicar os filtros e a exportação não gera arquivo.
- **Dashboards:** desde a versão 5.249.0, o `<mad-dashboard-tabs>` não abria nenhuma aba: a tela ficava só com a barra de abas, sem conteúdo. Voltou a funcionar.
- **Dashboards:** voltar do navegador de outra tela para uma tela com `<mad-dashboard-tabs>` mudava o endereço, mas a tela continuava a outra. Agora a tela com as abas volta, na aba em que estava; se a outra tela tinha alteração não salva com `confirm-leave`, o aviso aparece antes.

## [5.337.1] — 2026-11-24

### Correções

- **Chat IA:** quando o provedor de IA falha (sem crédito, fora do ar, pedido recusado), o chat mostra só uma mensagem neutra: IA indisponível no momento ou erro do pedido. O detalhe técnico do provedor não vai mais ao navegador; fica no log do servidor, sem ids nem chaves.

## [5.337.0] — 2026-11-24

### Novidades

- **Chat IA:** o Copilot do sistema segue as skills criadas no MCP Server do Studio: o prompt leva só o nome e quando usar cada uma, e as instruções são lidas quando o pedido combina. Uma skill não executa nada nem muda as permissões do usuário.

## [5.336.1] — 2026-11-24

### Correções

- **Formulário:** no modo Visualizar, o Numérico, o CEP, o CNPJ, a Hora, o Período, as escolhas múltiplas e outros campos apareciam como caixa de digitar. Agora mostram rótulo e valor no formato do idioma; vazio sai como "—".

## [5.336.0] — 2026-11-24

### Novidades

- **Listagem (grid):** um campo calculado do Model pode dizer em quais colunas filtra e busca: `#[FilterBy('cpf', 'cnpj')]` no accessor. O filtro da coluna, o campo do painel de filtros e a busca da listagem procuram nessas colunas, com o operador escolhido. Sem a declaração, nada muda.

## [5.335.1] — 2026-11-23

### Correções

- **Campos:** com a máscara escolhida por outro campo (`mask-by`) e "Remover máscara" (`strip-mask`) ligado, o Salvar recusava o CPF ou CNPJ digitado com "não pode ter mais que 14 caracteres". Agora a máscara sai antes de conferir e de gravar: o banco recebe só os números.

## [5.335.0] — 2026-11-23

### Novidades

- **Listagem (grid):** `<mad-grid title="Resultado da pesquisa">` mostra um título na barra da listagem, ao lado do botão de atualizar, no mesmo estilo do título do painel de filtros. Aceita chave de tradução (`:title="__('chave')"`); sem título, nada muda.

## [5.334.2] — 2026-11-23

### Correções

- **Campos:** a Posição no mapa com `geocode-from` volta a achar o endereço quando o CEP e o número estão entre os campos. Antes o pino não aparecia e o campo dizia "Endereço não encontrado".
- **Campos:** quando a rua não está no mapa do OpenStreetMap, a Posição no mapa põe o pino no bairro ou na cidade e avisa que a posição é aproximada, para você arrastar o pino até o local certo.

## [5.334.1] — 2026-11-23

### Correções

- **Formulário:** no modo Visualizar (e no `<mad-form read>`), os campos de imagem, arquivo, vários arquivos, avatar e assinatura mostram só o arquivo para ver ou baixar. Antes apareciam Girar, Remover, câmera e o envio de arquivo.
- **Detalhe:** no modo Visualizar, o `<mad-detail-form>` mostra só a lista dos itens, sem Adicionar, Editar, Remover nem célula editável; na lista de campos, a célula de arquivo não deixa escolher nem remover arquivo.

## [5.334.0] — 2026-11-23

### Novidades

- **Campos:** o campo de texto troca a máscara pelo valor de outro campo: com `mask-by="tipo_fj"` e `mask-map="F:cpf,J:cnpj"`, vira CPF ou CNPJ conforme o tipo escolhido, na hora e já certo na edição; valor fora da lista fica sem máscara (estrangeiro). Com `validate-document`, o Salvar confere o documento pelo mesmo tipo.

## [5.333.1] — 2026-11-23

### Melhorias

- **Upload:** imagens, áudios e anexos já abertos numa tela que se atualiza sozinha (caixa de entrada, painel) não são baixados de novo a cada atualização: o navegador reaproveita o arquivo. A tela fica mais leve e o servidor não sobrecarrega.

## [5.333.0] — 2026-11-21

### Novidades

- **Chat:** a IA do app (Chat IA e Copilot) aceita a chave direta do Google (Gemini), da OpenAI e da xAI (Grok), ao lado de OpenRouter, Anthropic e Mad Coding Plan. Escolha o provedor e cole a chave em Preferências › IA (fica cifrada no servidor) ou use `GEMINI_API_KEY`, `OPENAI_API_KEY` ou `XAI_API_KEY` no `.env`.
- **Chat:** a lista de modelos do Google, da OpenAI e da xAI vem da sua própria chave, pelo botão "Carregar modelos". Sem modelo escolhido, vale o padrão do provedor.

### Melhorias

- **Chat:** quando o provedor recusa ou interrompe a resposta (chave inválida, modelo sem acesso, limite de tokens), o chat mostra o motivo em vez de ficar sem resposta.

### Atenção

- **App gerado:** num app que já existe nada muda até você escolher um dos provedores novos. Para ver as opções, atualize o framework (card Mad Framework) e a tela de Preferências (Central de Comando › Código Fonte). Com Google, OpenAI ou xAI escolhido, o Copilot usa essa chave mesmo com o Mad Coding Plan ligado.

## [5.332.0] — 2026-11-20

### Novidades

- **Listagem (grid):** o filtro avançado (`<mad-custom-filters>`) ganha grupos. Em "Adicionar grupo", o usuário junta condições entre parênteses, cada grupo com o seu "todas" ou "qualquer uma": (Situação não contém R ou Situação está vazio) e Estoque maior que 0. Os filtros já salvos continuam valendo.

### Atenção

- **Listagem (grid):** no filtro avançado, "não contém" agora também traz os registros com o campo vazio. Um filtro salvo com "não contém" pode passar a mostrar mais registros. O "não contém" do filtro da coluna não mudou.

## [5.331.2] — 2026-11-19

### Correções

- **API REST:** criar um registro com itens pela API, como um pedido com os itens e os prazos, dava 422 "O campo pedido id é obrigatório." mesmo com tudo certo, e editar dava o mesmo erro em toda linha que não repetia o `pedido_id`. Agora a linha do detalhe não precisa mandar a chave do registro principal: ela vem dele, como sempre veio na gravação, e um valor diferente no corpo continua ignorado. As outras regras da linha seguem valendo.

### Atenção

- **API REST:** o erro de uma linha de detalhe passa a vir com a lista e a posição da linha, como `pedido_item.1.produto_id`, em vez de só `produto_id`. Quem lê a chave do erro de um detalhe no próprio sistema deve usar o nome novo. O erro de um campo do registro principal continua com o nome do campo.

## [5.331.1] — 2026-11-19

### Correções

- **Detalhe:** ao editar uma linha do `<mad-detail-form>` e clicar em Atualizar, a grade trocava dia e mês da data quando o dia ia até 12 (10/11/2026 aparecia como 11/10/2026), também na data e hora. Agora a grade mostra a mesma data do campo. A data gravada no banco já saía certa.
## [5.331.0] — 2026-11-19

### Novidades

- **Campo CNPJ:** a opção `accept-cpf`, desligada por padrão, faz o mesmo campo aceitar CPF ou CNPJ. A máscara segue o que se digita: CPF até 11 dígitos, CNPJ a partir do 12º caractere. A consulta e o preenchimento dos outros campos só rodam com o CNPJ completo, nunca com um CPF; a lupa com um CPF só avisa que a consulta é para CNPJ. Com `validate-document`, o navegador e o Salvar conferem o CPF ou o CNPJ. Sem a opção, o campo continua aceitando só CNPJ.

## [5.330.0] — 2026-11-19

### Novidades

- **Detalhe:** `<mad-col visible-when="{tipo_obs} != 'A'">` na listagem do `<mad-detail-form>` mostra o valor da célula só nas linhas em que a condição vale, com os campos da própria linha. A coluna e o cabeçalho continuam; nas outras linhas a célula fica vazia.

### Correções

- **Detalhe:** "Oculta" (`hidden`) e a condição de exibição (`display-condition`) da coluna agora escondem a coluna na listagem do `<mad-detail-form>`, como na `<mad-grid>`. Antes eram ignoradas e a coluna aparecia.

## [5.329.1] — 2026-11-18

### Correções

- **Telas:** o JS próprio da tela (`<div data-mad-js="NomeDaTela">`) não rodava quando a tela abria numa cortina ou numa janela pelo app: pelo menu, pelo Editar da listagem ou por um botão. A classe `MadApp.NomeDaTela` existia e o CSS da tela valia, mas o `init` não era chamado. Agora ele roda uma vez em cada abertura e de novo depois de um redesenho da tela. Só a página aberta direto pelo endereço já funcionava.

## [5.329.0] — 2026-11-18

### Novidades

- **App:** o app passa a carregar o CSS e o JS globais do projeto, `public/app/custom/app.css` e `public/app/custom/app.js`, quando eles existem. São arquivos do projeto: a atualização do framework não mexe neles. É onde as telas importadas do 4.0 guardam o próprio CSS, com classes que levam o prefixo da tela, e a própria classe de JS.
- **Telas:** JS próprio de uma tela sem `<script>` no Blade. Um elemento `<div data-mad-js="NomeDaTela">` chama `MadApp.NomeDaTela.init(elemento)` quando a tela abre, numa cortina, numa janela ou depois de um redesenho. A classe fica no JS global do projeto, por exemplo `MadApp.PesquisaPrecoBuscaForm = class { static init(root) { … } };`. Erro no JS de uma tela não para as outras.

## [5.328.0] — 2026-11-18

### Novidades

- **Detalhe:** `<mad-detail-form action-side="left">` leva a coluna de ações da listagem para a esquerda, como na `<mad-grid>`. Sem o atributo, as ações continuam à direita, como antes.

## [5.327.0] — 2026-11-18

### Novidades

- **Listagem:** nova ação **Visualizar** (olho) na grade, ligada por `<mad-grid view-action>` e desligada por padrão. Ela fica logo depois do Editar e abre o mesmo formulário só para leitura: os campos aparecem como texto, os botões que gravam somem e o servidor recusa salvar, incluir, editar, excluir e as ações próprias da tela nesse modo, mesmo que alguém tente por fora. Aparece para quem tem a permissão **Visualizar** da tela. Sem Editar na grade, informe a tela: `view-action="PessoaForm"`. Ação própria que só lê, como imprimir, continua valendo se a tela a listar em `protected static array $viewActions = ['onImprimir'];`. Pelo código, `$this->viewOnly()` no `onEdit` abre o registro do mesmo jeito.

## [5.326.3] — 2026-11-18

### Correções

- **Formulário:** campo de data ou de data/hora desabilitado ou somente leitura, e vazio, fica em branco. Antes mostrava a máscara "dd/mm/aaaa" em cinza, como se faltasse preencher um campo que não aceita digitação. Vale também para o campo bloqueado por condição (Desabilitar quando, Somente leitura quando). Campo editável continua com a máscara.

## [5.326.2] — 2026-11-17

### Correções

- **API REST:** o **Nome da propriedade de detalhe** da API Controller passa a valer. Os itens vêm e vão no JSON com esse nome no index, show, store e update (`$details = ['precos' => 'precoVolumeProdutos']`), e não mais com o nome da relação. Na entrada, a chave com o nome da relação continua aceita. A validação, os campos obrigatórios do item, `beforeSaveDetail`/`afterSaveDetail` e o relatório de campos ignorados seguem iguais. API Controller sem esse nome preenchido não muda.

### Atenção

- **API REST:** quem preencheu o Nome da propriedade de detalhe e já lia os itens pela chave da relação passa a recebê-los no nome configurado depois de salvar a API Controller de novo.

## [5.326.1] — 2026-11-17

### Correções

- **Central de Comando:** logo depois de publicar o projeto pelo Deploy SSH ou pelo .zip, a aba **Código Fonte** não mostra mais "Atualização disponível" com o tema e as imagens (logo, favicon, CSS do tema) que já estão no servidor. Eles só aparecem quando o arquivo do servidor é diferente do que está no MadBuilder.

## [5.326.0] — 2026-11-17

### Novidades

- **Telas:** nova opção **Visível para** na aba, na seção (card), na grade e no campo: `visible-groups="rh, financeiro"` (grupos de permissão, pelo código) e/ou `visible-users="joao.silva"` (logins). Para quem não está na lista, o bloco é tirado no servidor: não vai no HTML nem nos dados da tela, e o Salvar ignora o que chegar para os campos dele — a coluna fica com o valor do banco. Basta casar um grupo (inclusive os que vêm do papel ou da unidade) ou um login. O administrador dono sempre vê; grupo ou login que não existe mais não libera ninguém. Junto com a condição (`visible-when`), as duas valem. Sem a opção, nada muda.

### Atenção

- **Visível para:** é restrição de tela, não permissão do dado. O mesmo dado pode aparecer numa listagem, numa exportação ou na API: restrinja também lá.

## [5.325.0] — 2026-11-17

### Correções

- **Instalador:** instalar o projeto num servidor em que só o arquivo `.env` (e não a pasta do projeto) é do usuário do servidor web não trava mais o sistema. O instalador grava no próprio `.env` e, quando não consegue gravar, avisa ANTES de mexer no banco, com o comando para dar a permissão. Antes, as tabelas eram criadas, o `/install` fechava e o login dava erro 500.
- **Instalador:** as mensagens de erro do `/install` aparecem numa janela no meio da tela; antes saíam sem formatação, no rodapé da página.
- **Instalador:** o `.env` que já existia perde a leitura de "outros" ao ser gravado (o projeto baixado chegava com `644`, com a chave do app e a senha do banco legíveis por qualquer usuário do servidor).
- **Arquivos temporários:** a pasta `storage/app/mad-tmp` passa a ser criada com acesso do grupo do servidor web, sem acesso de "outros". Antes ela nascia só do usuário do servidor web, e a atualização pelo Deploy SSH parava no backup ("Permission denied").
- **Leia-me do projeto:** pede o `chown` na pasta inteira e `chmod 640` no `.env`, lista as 15 extensões do PHP e explica que o token do `/install` é o `INSTALL_TOKEN` do `.env`.

## [5.324.0] — 2026-11-17

### Novidades

- **Campos:** a opção **Validar documento** ganhou tipos: Cartão SUS (CNS), RENAVAM, chassi, placa e chave Pix. Escolha o tipo no campo de texto (`validate-document="cns"`, `"renavam"`, `"vin"`, `"placa"` ou `"pix"`), com ou sem máscara. O campo confere o formato e o dígito verificador ao sair dele e de novo no Salvar, com a mensagem embaixo do campo, sem consultar nenhum serviço de fora. O chassi confere o dígito da posição 9 só nos de origem que o exigem (América do Norte e China); o brasileiro confere o formato. A chave Pix aceita CPF, CNPJ, e-mail, celular com +55 ou chave aleatória. Campo vazio só dá erro se for obrigatório. Sem a opção, nada muda; a opção sem tipo continua pegando o tipo da máscara de CPF ou CNPJ.

## [5.323.0] — 2026-11-17

### Novidades

- **Campos:** nova opção **Validar documento** (`validate-document`) nos campos com máscara de CPF, de CNPJ e de CPF/CNPJ, e no campo CNPJ. Vem desligada. Ligada, o campo confere o dígito verificador ao sair dele e de novo no Salvar, com a mensagem embaixo do campo, e recusa sequências repetidas como 000.000.000-00 e 11.111.111/1111-11. O CNPJ com letras (formato novo da Receita) também é conferido. Campo vazio só dá erro se for obrigatório. Sem a opção, nada muda.

## [5.322.0] — 2026-11-17

### Novidades

- **Field List:** nova coluna do tipo **Data/Hora** (`type="datetime"`). Usa o mesmo calendário da coluna Data, com hora e minuto: na tela aparece `dd/mm/aaaa hh:mm` (no formato do idioma do app) e no banco grava `AAAA-MM-DD HH:MM:SS`. Ao editar um registro salvo, a data e a hora voltam certas. A coluna Data e as outras não mudam.

## [5.321.2] — 2026-11-16

### Correções

- **App gerado:** a revisão de migration gerada em outro dia agora substitui a revisão do mesmo passo que ficou pendente. Antes, as duas eram tratadas como passos diferentes, e a velha, com erro, seguia travando o **Migrar pendentes**.
- **App gerado:** na Central de Comando › Migrations, a conexão não conta mais a revisão superada como pendente, e o **Ver alterações** mostra as views novas, alteradas e removidas, não só as tabelas.

## [5.321.1] — 2026-11-16

### Correções

- **App gerado:** uma revisão de migration pendente com erro não trava mais as revisões mais novas do mesmo passo. **Migrar pendentes** roda só a mais nova, avisa no console quais pulou e, depois de aplicada, tira as antigas da lista (ficam guardadas em `storage/mad/migrations-superseded`). Revisão já aplicada nunca é tocada.

## [5.321.0] — 2026-11-16

### Novidades

- **Abas, Card e Grade:** o "Visível quando", que já existia nos campos, no botão e na Seção, agora vale também na Aba, no Card e na Grade, com as mesmas condições. A aba escondida some da tira de títulos: se ela estava aberta, abre a primeira aba visível, e se todas ficarem escondidas, as abas somem. O card e a grade somem e voltam junto com a condição. Os campos de dentro seguem a regra da Seção: continuam sendo enviados e não seguram o Salvar.

## [5.320.2] — 2026-11-16

### Correções

- **Detail Form:** campos de data e de data e hora no detalhe (mestre-detalhe) agora salvam. Antes, ao salvar, a linha voltava com "Um dos valores informados não está no formato esperado" no PostgreSQL e no MySQL, porque a data ia para o banco do jeito que aparece na tela (16/11/2026 13:40). Agora ela é gravada no formato do banco, um campo vazio fica sem valor, uma data que não existe (31/02) aponta a linha e o campo antes de salvar, e a lista mostra a data no formato do campo, também depois de recarregar.

## [5.320.1] — 2026-11-16

### Correções

- **App gerado:** com "Nome do usuário nas mensagens" ligada, as perguntas e os avisos que a própria tela mostra também saem com o primeiro nome: "Há alterações que não foram salvas…" ao fechar uma janela, a confirmação de excluir e os avisos de CEP, CNPJ e envio de arquivo. Antes, só os avisos que vinham do servidor traziam o nome.

## [5.320.0] — 2026-11-16

### Novidades

- **CEP:** a busca de CEP agora traz também o país: `pais_cod` (1058, o código do Brasil que a nota fiscal eletrônica pede) e `pais` (Brasil). Junto com o código do município, que já vinha em `cidade_cod_ibge`, os dois campos da NF-e podem ser preenchidos pelo CEP. Quem já mapeou os campos não precisa mudar nada.

## [5.319.1] — 2026-11-16

### Correções

- **Detalhe:** no Detail Form, a coluna de dinheiro da lista mostrava sempre 2 casas, mesmo com o campo do sub-formulário guardando mais: um valor de 0,035426 aparecia como R$ 0,04. Agora a coluna mostra as casas que o campo declara, na linha que já existia, na linha nova ou editada e no total. Vale também para a coluna de número sem casas escolhidas e para os formatos "Real" e "Número". Coluna com casas escolhidas (como "4 casas decimais") continua igual.

## [5.319.0] — 2026-11-16

### Novidades

- **Formulário:** nova função `addMinutes()` no valor de "Preencher valor quando": `fill-value="addMinutes({horario_inicio}, {tempo_atendimento})"` soma minutos a uma hora ou a uma data e hora, passando da meia-noite. O `+` continua juntando texto.

## [5.318.1] — 2026-11-15

### Correções

- **Formulário:** o Texto livre com `valign="field"` ficava alguns pixels acima da caixa do campo quando o tema dá margem ao rótulo dos campos. Agora acompanha o rótulo e fica na altura da caixa.

## [5.318.0] — 2026-11-15

### Novidades

- **Formulário:** o Texto livre (`<mad-text>`) ganhou alinhamento vertical (`valign`): `middle`, `bottom` ou `field`, que põe o texto na altura da caixa do campo ao lado — um "%" ao lado de "ISS (%)" fica alinhado com a caixa. Sem a opção, nada muda.

## [5.317.2] — 2026-11-15

### Correções

- **Campos:** no **Spinner Numérico**, um número digitado fora do **Mínimo** e do **Máximo** era gravado: com máximo 10, digitar 50 e salvar gravava 50. Os botões − e + já paravam no limite, mas o valor digitado passava. Agora o Salvar recusa e mostra a mesma mensagem de mínimo e máximo dos campos de número e dinheiro. O mesmo vale para o campo de faixa (**Range**).

## [5.317.1] — 2026-11-15

### Correções

- **Abas:** no modo "Uma página por vez em abas", ao chegar no limite de 20 abas a tela nova não abria, e o único sinal era um aviso pequeno no canto da tela, que sumia em 4 segundos e saía sempre em português. Agora abre uma caixa de aviso no centro, no idioma do app: "Você atingiu o limite de 20 abas abertas. Feche uma aba para abrir outra." A aba inicial conta nas 20.

## [5.317.0] — 2026-11-15

### Novidades

- **Formulário:** a Seção ganhou aparência para o título e o subtítulo — cor, tamanho, peso, itálico e fonte (`title-color`, `title-size`, `title-weight`, `title-italic`, `title-font` e os mesmos com `subtitle-`) — e cor de fundo (`bg`). A fonte vem da lista do editor de temas. Seção sem essas opções fica igual.

## [5.316.1] — 2026-11-15

### Correções

- **Listagem:** no layout ERP, numa listagem com as ações, uma coluna curta (código, sigla, data, valor) e o título, a coluna curta ficava larga e deixava um espaço grande antes do título. Agora as ações e as colunas curtas ficam do tamanho do conteúdo e o título usa o resto da largura. Vale também com duas ou três colunas curtas. Listagem com outra coluna de texto além do título não muda.

## [5.316.0] — 2026-11-15

### Novidades

- **App gerado:** nova opção "Nome do usuário nas mensagens", em Propriedades do projeto › Layout no Studio. Ligada, os avisos do sistema saem com o primeiro nome de quem está logado, como "Luciano, registro salvo com sucesso!". Vem desligada; sem usuário logado, a mensagem sai como antes.

## [5.315.2] — 2026-11-14

### Correções

- **Formulário:** a ação pronta Fechar (`close`) ligada no botão Salvar do formulário fechava a janela e também enviava o formulário, gravando os dados. Agora o botão com Fechar só fecha.

## [5.315.1] — 2026-11-14

### Melhorias

- **Chat IA:** o chat do sistema (o do app logado) também passou a falar português com acento ao cancelar, recusar ou confirmar uma ação: "Ação cancelada. Nada foi alterado.", "Esta confirmação expirou…", "Você não tem permissão…". O mesmo vale para os avisos de erro que uma ação devolve ("Parâmetro obrigatório ausente", "Registro não encontrado").

### Correções

- **Chat IA:** no chat do sistema, um valor enviado na aprovação que o cartão não deixa editar era ignorado e a ação rodava mesmo assim. Agora a ação é recusada e nada é alterado.

## [5.315.0] — 2026-11-14

### Novidades

- **Formulário:** `<mad-btn close>` é a ação pronta **Fechar**: fecha a cortina ou o modal em que o botão está, sem gravar nada; em página inteira, volta para a tela anterior. `close="TelaList"` diz para onde ir quando não há tela anterior.
- **Layout:** novo `<mad-text>` para escrever um texto solto em qualquer lugar da tela, com tamanho, peso, cor, tom e alinhamento. Acompanha o tema claro/escuro e não grava nada.
- **Layout:** cortina e modal sem título mostram o X de fechar no canto, por cima do conteúdo e sem faixa de cabeçalho. Com uma Seção no topo, o X fica na linha do título dela. Antes, sem título, não havia X. Janela com título não muda.
- **Campos:** o destaque do campo ganha borda: `input-border-color`, `input-border-width` (1 a 6 px) e `input-border-sides` (`top`, `right`, `bottom`, `left`, separados por vírgula; vazio = todos). Vale para texto, número, moeda, data, hora, combo, seleção múltipla, período e textarea. A altura do campo não muda, e o foco e o vermelho de erro continuam por cima da borda. Campo sem essas opções fica como antes.

## [5.314.2] — 2026-11-14

### Melhorias

- **Chat IA:** as mensagens do cartão de confirmação saem em português com acento: "Ação cancelada. Nada foi alterado.", "Não consegui aplicar o que você mudou…", "Esta confirmação expirou…" e os avisos de erro de uma ação. Antes vinham sem acento ("Acao", "Peca a acao de novo").
- **Chat IA:** quando o assistente não consegue comentar o resultado de uma ação aprovada, o resumo mostra os dados com nome legível ("Pedido 12 · Total 40") em vez do nome técnico do campo ("pedido_id: 12").

## [5.314.1] — 2026-11-14

### Novidades

- **Log de requisições:** em **Logs › Requisições**, a ação **Detalhe** abre a requisição com método, URI, programa, login, duração, IP, query, cabeçalhos e corpo (payload), com o JSON indentado. Só abre para quem já vê a tela.

### Melhorias

- **Log de requisições:** corpo, query e URI também escondem CPF, CNPJ e número de cartão, em qualquer nível do JSON e no form-data, além de senhas e tokens. Linhas antigas aparecem mascaradas na lista, na exportação e no detalhe.
- **App gerado:** o card **Vendor** da Central de Comando acrescenta ao `composer.json` o repositório do Mad Framework no GitHub (só para `madbuilder/framework`) quando o servidor tem git. Assim o framework é encontrado pela tag mesmo com o Packagist atrasado.

### Correções

- **Telas:** com notificações, correio ou chat em tempo real ligados, abrir uma tela às vezes perdia o que ela guardou ao carregar (colunas da listagem, filtros lembrados, estado do calendário, do kanban e da agenda), e a ação seguinte saía errada, como a linha da listagem em branco depois de salvar. Agora a conexão do tempo real não apaga mais esse estado.
- **App gerado:** o card **Vendor** falhava com "fixed to … by a partial update" quando o Laravel novo pedia uma dependência mais nova. Agora ele atualiza as dependências junto.

### Atenção

- **App gerado:** num app já publicado, o detalhe do log e o card Vendor novo chegam por **Código Fonte › Atualizar código**; o mascaramento novo, por **Atualizar framework**. Sem git no servidor, o card não mexe no `composer.json` e avisa.

## [5.313.4] — 2026-11-14

### Correções

- **Chat IA:** depois de aprovar uma ação no cartão, se o assistente não conseguisse comentar o resultado (IA fora do ar, sem crédito, demora), o chat mostrava um erro mesmo com a ação já gravada. A pessoa achava que tinha falhado, pedia de novo e a venda saía em dobro. Agora o chat mostra o resumo do que foi gravado e nunca um erro nesse caso.
- **Chat IA:** um valor enviado na aprovação para um campo que o cartão não deixa editar (por exemplo, a quantidade de um item) era ignorado e a ação gravava o valor antigo. Agora a aprovação é recusada, nada é gravado e o chat avisa.

## [5.313.3] — 2026-11-14

### Correções

- **Listagens:** às vezes, depois de salvar um registro no formulário aberto pela listagem, a linha dele sumia da lista (ficava em branco) até recarregar a tela. Visto na tela Empresas: salvar uma empresa deixava só a outra na lista. O registro nunca foi apagado; agora a linha volta atualizada.

## [5.313.2] — 2026-11-14

### Correções

- **Chat IA:** no cartão de confirmação, mudar um valor que fica dentro de uma lista (a quantidade de um item da venda, por exemplo) não mudava nada: a pessoa aprovava e a ação gravava o valor antigo. Agora o cartão só deixa editar o que a ação realmente recebe; o resto aparece só para leitura. E se uma edição não puder ser aplicada, nada é gravado e o chat avisa.
- **Chat IA:** depois de aprovar uma ação no cartão, a resposta era só "Ação executada com sucesso". Agora o assistente conta o que foi feito com o retorno da ação (número do pedido, total, parcelas, link) e lembra desse resultado nas perguntas seguintes, sem consultar de novo.

## [5.313.1] — 2026-11-14

### Correções

- **Permissões:** o `php artisan mad:explain-access` dizia "A tela é do módulo  (pdv)", sem o nome do módulo, quando o motivo era o módulo fora da licença. Agora diz o nome, como "módulo PDV (pdv)".

## [5.313.0] — 2026-11-14

### Novidades

- **Permissões:** novo comando `php artisan mad:explain-access <tela> --user=<login> --unit=<id>` explica, sem gravar nada, por que um usuário abre ou não uma tela: se falta grupo ou perfil, se o módulo está fora da licença da empresa, se o usuário não tem o módulo na unidade, se a licença está inativa ou vencida. Diz também o caminho para resolver. A tela vai pelo nome (`FmMovimentosRpaList`) ou pelo endereço (`/app/FmMovimentosRpaList`).
- **Teste Online:** quando uma tela dá "Você não tem acesso a esta tela" no Teste Online do MadBuilder, o agente de IA agora sabe o motivo exato e não tenta mais "destravar" mexendo nas permissões ou na licença. No app publicado a recusa continua igual.

## [5.312.0] — 2026-11-14

### Novidades

- **Chat IA:** as ações personalizadas do MCP (criar uma venda, baixar um título…) recebem lista e objeto (tipo `json`), número, inteiro e sim/não já convertidos, e o assistente vê o tipo e a descrição de cada parâmetro. Quando a ação recusa por regra de negócio (`throw new \DomainException('Produto inativo.')`), o assistente mostra essa mensagem à pessoa em vez de um erro genérico.

### Correções

- **Chat IA:** uma ação personalizada que grava podia rodar direto, sem o cartão de confirmação. Agora toda ação que não é só de leitura abre o cartão e só grava depois que a pessoa aprova.

### Atenção

- **Chat IA:** uma ação personalizada só roda se estiver na lista liberada do app, que o MadBuilder escreve ao publicar o MCP (`MAD_MCP_CUSTOM_TOOLS`). Em `mcp.config.json` escrito à mão, ponha `Classe::metodo` nessa variável do `.env`.

## [5.311.3] — 2026-11-14

### Correções

- **App gerado:** a atualização do framework parava na 5.311.0. Esta versão entrega as correções da 5.311.1 (log de requisições da API REST) e da 5.311.2 (licença vazia), sem nada novo.

## [5.311.2] — 2026-11-14

### Correções

- **Licenças:** salvar a Empresa ou a Unidade com a seção Licença em branco criava um contrato vazio. A partir daí todo mundo da empresa, o administrador inclusive, levava "Você não tem acesso a esta tela" nas telas dos módulos licenciáveis. Agora a seção em branco não grava contrato, e o contrato vazio que já existe deixa de valer: as telas voltam sem mexer em nada. O próximo Salvar da Empresa ou da Unidade remove esse contrato vazio.

### Atenção

- **Licenças:** um contrato sem plano, cota, validade, dados do contratante, módulos avulsos nem assinatura agora vale como "sem contrato" e libera os módulos. Para bloquear uma empresa ou unidade, desligue o "Ativo" da licença.

## [5.311.1] — 2026-11-14

### Correções

- **Log de requisições:** com `rest` em `MAD_REQUEST_LOG_TYPES`, as chamadas à API REST do app (rotas de `routes/api.php`, com token) não apareciam em **Logs › Requisições**. Agora cada chamada gera uma linha, com `REST` e o controller na coluna **Programa** e o login do token. Token, `Authorization`, senha e outros segredos do corpo saem mascarados, como nas telas. Sem `rest` na lista, nada muda.

## [5.311.0] — 2026-11-13

### Novidades

- **Tema:** o tema pode mudar a fonte (`--mad-input-font`) e o peso (`--mad-input-weight`) do texto digitado nos campos: texto, número, moeda, data, hora, combo, seleção múltipla, período e textarea. Sem essas opções no tema, os campos ficam exatamente como antes.

## [5.310.2] — 2026-11-13

### Correções

- **Listagem:** no layout ERP, numa listagem com uma coluna só ao lado das ações (as outras ocultas), a coluna de ações ocupava metade da tabela e a de dados começava no meio da tela. Agora as ações ficam estreitas e a coluna de dados usa o resto da largura. O mesmo valia quando o seletor de colunas escondia as outras.

## [5.310.1] — 2026-11-13

### Correções

- **API REST:** um filtro com valor que não serve para o tipo da coluna, como a data `2026-09-31` (setembro tem 30 dias) ou um texto num campo numérico, fazia a API responder `500 Server Error` no PostgreSQL. Agora a resposta é `422`, com o nome do filtro e o motivo, por exemplo: `O filtro data_fim recebeu "2026-09-31", que não é uma data válida.` Os filtros com valores válidos funcionam como antes.

## [5.310.0] — 2026-11-13

### Novidades

- **Ações em lote:** `<mad-bulk-action preset="duplicate" open-form>` abre a cópia no formulário de cadastro, já preenchida (campos do `reset` vazios, " (cópia)" no campo do `mark`), e só grava quando você clica em Salvar; Cancelar descarta. Vale com um registro marcado e usa o formulário do Editar da linha, ou o de `form="PedidoForm"`.
## [5.309.1] — 2026-11-13

### Correções

- **Central de Comando:** na aba **Agendamentos**, as colunas **Última** e **Status** das tarefas agendadas do projeto ficavam sempre em "Nunca". Agora cada execução fica registrada, pelo cron, pelo **Executar agora** e pelo **Executar agendador**: a aba mostra quando a tarefa rodou, quanto tempo levou e se deu OK ou falhou, com a mensagem do erro. Tarefa pausada continua sem rodar, e as tarefas do próprio framework não mudam. O registro guarda os últimos 30 dias.

## [5.309.0] — 2026-11-13

### Melhorias

- **App gerado:** a aba **Código Fonte** da Central de Comando avisa quando uma rota de Studio › Rotas da API não veio do MadBuilder e diz o motivo (o `routes/api.php` do app é código próprio do projeto, um API Controller com erro) em vez de a rota simplesmente não aparecer.

### Correções

- **Agendador:** na Central de Comando, **Aprovar** na aba Agendamentos voltou a gravar o `routes/console.php` vindo do MadBuilder, com backup e desfazer. Antes parava em "Destino bloqueado (routes)".

## [5.308.4] — 2026-11-13

### Correções

- **Campos:** o campo de data com **Mostrar dia da semana** escondia o dia quando a tela abria com o cursor nele, como no formulário em janela com a data como primeiro campo: o dia só aparecia depois do Tab. Agora o dia fica à vista até você clicar ou digitar no campo.

## [5.308.3] — 2026-11-13

### Correções

- **Central de Comando:** a aba **Agendamentos** mostrava só `mad:webhook:tick` e `mad:request-log:purge` e escondia as tarefas agendadas do projeto (as do Agendador do MadBuilder, como "Exportar clientes pendentes") e as do framework. Agora lista todas, com **Executar agora** e pausar/retomar em cada uma. As tarefas rodavam normalmente pelo cron: só não apareciam na lista. A frequência também aparece em texto para qualquer intervalo (ex.: "A cada 10 min").

## [5.308.2] — 2026-11-13

### Correções

- **Listagem:** num app instalado numa subpasta da hospedagem (ex.: `public_html/app/`, com o endereço terminando em `/app/public/`), o **Baixar** do export em CSV, Excel e PDF dava "arquivo não encontrado" (o navegador mostrava "Falha - Nenhum arquivo"). Agora o arquivo baixa. O mesmo valia para os links de download de arquivos enviados e de imagens guardadas no banco. Não precisa trocar o `.htaccess`: basta atualizar o framework.

## [5.308.1] — 2026-11-13

### Correções

- **Detalhe:** o valor de um campo numérico do detalhe aparece na grade com as mesmas casas do campo, na linha carregada e na recalculada (ex.: 479,94 em vez de 479.94). Precisa do Mad Framework 5.308.1 ou mais novo.

## [5.308.0] — 2026-11-13

### Correções

- **Detalhe:** o campo calculado de uma linha que lê o formulário principal ligado por relação (ex.: **Saldo** = **Estoque atual** da Peça menos a **Quantidade**) recalcula as linhas que já estavam na grade quando o campo do mestre muda, como as linhas novas. Antes só a linha nova recalculava. Precisa do Mad Framework 5.308.0 ou mais novo.

## [5.307.0] — 2026-11-13

### Correções

- **Formulário:** o campo do formulário ligado pela relação do combo (ex.: **Estoque atual** da Peça) mostra o valor ao abrir um registro existente, em campos numéricos, de texto e de moeda. Antes ficava vazio até trocar o combo. Precisa do Mad Framework 5.307.0 ou mais novo.

## [5.306.0] — 2026-11-13

### Correções

- **Formulário:** o campo do formulário ligado pela relação do combo (ex.: **Estoque** da Peça, com o combo **Peça**) mostra o valor ao abrir um registro e preenche ao trocar a escolha, sem mexer na tela. Funciona em páginas que já existem, depois de atualizar o framework. Precisa do Mad Framework 5.306.0 ou mais novo.

## [5.305.0] — 2026-11-12

### Correções

- **Formulário com detalhe:** a fórmula do sub-form e da coluna calculada lê também os campos do formulário principal ligados por relacionamento, como `{@produto->estoque}`. Antes esses campos não apareciam no editor e a fórmula não calculava. Precisa do Mad Framework 5.305.0 ou mais novo.

## [5.304.0] — 2026-11-12

### Novidades

- **Listagem:** a edição na célula ganhou o tipo **switch**: a coluna mostra uma chave liga/desliga, e o clique alterna e grava a linha na hora, sem abrir o formulário. Os valores gravados são configuráveis (`edit-on`/`edit-off`): 1/0 por padrão, `true`/`false` para coluna booleana ou `S`/`N`. Vazio ou nulo aparece desligado. No modo **Sempre visível** um clique alterna; no **Duplo clique**, só o duplo clique. Quem não pode editar a tela vê a chave desabilitada. Se a gravação falhar, a chave volta e o motivo aparece na célula.

## [5.303.0] — 2026-11-12

### Novidades

- **Rotinas:** "Repetir pelo intervalo": uma volta por horário entre um início e um fim, de N em N minutos ou horas. De 08:00 a 12:00, de 30 em 30 minutos, são 8 voltas (08:00 … 11:30), e o horário de cada volta pode ir para o registro criado. Serve para gerar horários de atendimento.
- **Rotinas:** o **Período** soma também minutos e horas, além de dias, meses e anos. Funciona em hora (08:00 + 30 minutos = 08:30) e em data e hora.

### Correções

- **Formulário com detalhe:** a coluna de data da lista de itens do formulário segue o **Formato de data** escolhido, igual à listagem. Hora mostrava "Invalid Date", qualquer formato saía como a data do navegador, e a data podia aparecer um dia antes.

## [5.302.0] — 2026-11-12

### Novidades

- **Rotinas:** parâmetro do tipo **Seleção**, com a lista de opções (valor e rótulo) definida na rotina. Um valor fora da lista é recusado com uma mensagem que mostra o valor recebido e as opções válidas, e nada é gravado.

### Correções

- **Rotinas:** o **Obrigatório** do parâmetro não era conferido: a rotina rodava com o valor vazio. Agora, executada pelo botão ou pela ação de linha **Executar rotina**, ela recusa o parâmetro obrigatório vazio com uma mensagem que diz qual parâmetro falta. Ao salvar e ao excluir a rotina continua rodando sem parâmetros, como antes.

## [5.301.0] — 2026-11-12

### Novidades

- **Campo de data:** `<mad-date-field>` e `<mad-datetime-field>` ganharam `weekday="short"` ou `weekday="long"`: fora da edição o campo mostra o dia da semana junto da data ("Ter, 24/03/2026" ou "Terça-feira, 24/03/2026"), no idioma do app. Ao clicar para digitar volta a data pura; a digitação e o valor gravado não mudam. No formulário em leitura o dia também aparece. Campo sem `weekday` fica como antes.

### Melhorias

- **Listagem:** no formato de data da coluna, o nome do dia ou do mês que abre o texto sai com inicial maiúscula: `date="l, d/m/Y"` mostra "Terça-feira, 24/03/2026". No meio do texto continua como o idioma escreve ("24 de março de 2026").

## [5.300.0] — 2026-11-12

### Melhorias

- **Listagem (busca):** a busca geral também acha pelo texto das opções fixas da coluna. Digitar "segunda" encontra os registros gravados com `1` quando a coluna lista `1:Segunda` no filtro de seleção (`filter-opts`), na edição em seleção ou no selo. Vale sem acento e sem diferenciar maiúsculas.

## [5.299.0] — 2026-11-12

### Novidades

- **Detail Form:** `{@campo}` lê um campo do formulário principal na coluna calculada (`evaluate`, por exemplo `{qtd} * {@percentual}`) e no campo calculado do sub-form (`compute`). As linhas recalculam quando esse campo muda, inclusive as já carregadas, e o valor gravado é o que a tela mostra. Fórmulas sem `{@` não mudam.

## [5.298.0] — 2026-11-12

### Correções

- **Conciliação:** o `<mad-reconcile>` numa tela comum (formulário Livre) agora concilia. Conciliar automático, confirmar, rejeitar, casar à mão e desfazer funcionam sem trocar a classe da tela para `MadReconcile`.
- **Conciliação:** com `database` apontando para uma conexão sem as tabelas da conciliação, os grupos conciliados passam a ficar na conexão principal do app, onde elas são criadas. Antes cada clique dava erro de tabela inexistente.

## [5.297.0] — 2026-11-12

### Novidades

- **Lista de itens:** a fórmula de uma coluna calculada lê um campo do formulário principal com `{@campo}` (ex.: `{qtd} * {@percentual}`). Quando o campo do mestre muda, todas as linhas recalculam.

## [5.296.0] — 2026-11-12

### Correções

- **Listagem (busca):** a busca por campo de relação (`:search-columns="['ambiente->descambiente']"`) em tabela de outra conexão de banco mostrava a listagem inteira quando nenhuma linha casava. Agora, sem resultado, a listagem fica vazia.

## [5.295.0] — 2026-11-11

### Novidades

- **IA do app:** sem chave própria em **Preferências › IA**, a Central de Comando e as telas que usam IA passam a responder pelo Mad Coding Plan de quem mantém o sistema, quando o projeto foi publicado com ele ligado. Sem plano ativo, com a franquia da semana esgotada ou sem nada configurado, a IA diz o motivo em vez de um erro genérico.
- **Preferências › IA:** a aba mostra de onde vem a IA do sistema (chave própria ou Mad Coding Plan, com o uso da franquia da semana) e ganhou o botão **Verificar agora**.
- **IA do app:** com chave própria, o modelo padrão passou a ser o Haiku atual: `claude-haiku-5-5` na Anthropic e `anthropic/claude-haiku-5.5` no OpenRouter.

## [5.294.0] — 2026-11-11

### Novidades

- **Integrações:** a biblioteca da plataforma ligada em Integrações, como o Google Agenda, sobe junto com o app. Desligada, ela para de rodar a partir da publicação seguinte, mesmo num servidor onde os arquivos antigos ficaram.

## [5.293.0] — 2026-11-11

### Novidades

- **Integrações:** pacote opcional ligado no MadBuilder (Propriedades do projeto › Integrações) ganha a própria aba em Preferências e em Configurações da conta. É por ela que o Google Agenda é configurado pelo administrador e conectado por cada usuário.
- **Central de Comando:** o card Vendor tira do app o pacote opcional que foi desligado em Integrações. As tabelas que o pacote criou ficam no banco.

### Melhorias

- **Configurações da conta:** o endereço aceita `?tab=` para abrir direto numa aba, como `?tab=account` para a Segurança.

## [5.292.0] — 2026-11-10

### Novidades

- **App gerado:** o Model pode declarar as colunas que guardam arquivo enviado, com `protected array $madFiles = ['foto', 'anexos'];`. Quando o registro é excluído de verdade (pela listagem, em lote, pela API ou pelo código), os arquivos dele saem do disco, e os das filhas que o banco apaga junto também. Na lixeira nada sai, e sem a declaração nada muda.
- **Listagem (grid):** no Excluir de um registro com arquivo, a pergunta passa a dizer "Excluir este registro e os arquivos dele?". Na exclusão em lote, "e os arquivos deles".

### Melhorias

- **App gerado:** a exclusão por filtro do serviço de registro (`deleteAll`) passa a excluir um registro por vez quando o Model declara colunas de arquivo, para os arquivos saírem junto. Sem a declaração, continua igual.

## [5.291.0] — 2026-11-10

### Novidades

- **App gerado:** num Model com lixeira, `$registro->forceDelete()` exclui de verdade: a linha sai do banco. O `delete()` continua só mandando o registro para a lixeira.

### Correções

- **Listagem (grid):** excluir um registro que vai para a lixeira não pergunta mais "Excluir tudo?" listando as filhas. Elas não vão junto: ficam como estão, e restaurar o registro as encontra.

## [5.290.0] — 2026-11-10

### Melhorias

- **Listagem (grid):** o filtro da coluna e o filtro avançado (`<mad-custom-filters>`) passam a aceitar campo com até 5 níveis de relação, como `{produto->divisao->subgrupo->grupo->nome}`. Antes, acima de 3 níveis o filtro era ignorado e a listagem vinha inteira.

## [5.289.0] — 2026-11-10

### Novidades

- **Campos:** `align="left|center|right"` alinha o valor digitado e o placeholder em `<mad-input-field>`, `<mad-password-field>`, `<mad-textarea-field>`, `<mad-cep-field>`, `<mad-cnpj-field>`, `<mad-date-field>`, `<mad-time-field>`, `<mad-datetime-field>` e `<mad-spinner-field>`, como já faziam Número, Numérico e Moeda. Sem o atributo, nada muda.
- **Listagem (grid):** na edição em linha, o valor digitado segue o `align` da coluna (`<mad-col align="right">`). Coluna sem `align` continua como antes.
- **Upload:** o arquivo `.json` pode ter endereço público (`public`), como as imagens e o PDF, para uma animação Lottie, por exemplo. O conteúdo precisa ser um JSON válido, e ele é entregue só como dado, nunca como página.
- **Upload:** sem Tamanho máximo no campo, o `.json` público pode ter até 5 MB.

### Correções

- **Detalhe:** a linha do Detail Form excluída no Salvar agora leva junto o arquivo dela, público ou privado, com a pasta do público. Antes, o arquivo ficava no servidor sem dono.
- **Detalhe:** o arquivo fica quando a exclusão é lógica (a linha continua no banco, marcada como excluída), quando o Salvar falha e quando outra linha ainda usa o mesmo arquivo.

## [5.288.1] — 2026-11-10

### Correções

- **Campos:** no `<mad-spinner-field>` com início e fim (por exemplo, de 2026 a 2040), o botão "−" continuava desabilitado depois de somar, e o "+" não parava no fim. Agora os dois botões acompanham o valor a cada clique, digitação ou valor preenchido pela tela.
- **Listagem (grid):** na coluna editável do tipo spinner com edição ao clicar na célula, o "+" e o "−" mostravam o número novo e salvavam o anterior. Agora salvam o número que está na tela.

## [5.288.0] — 2026-11-10

### Novidades

- **Campos:** `fill-when` e `fill-value` preenchem o campo no momento em que a regra passa a valer. Com `fill-when="{situacao} == 'B'" fill-value="today()"`, escolher Baixada põe a data de hoje no campo.
- **Campos:** o `fill-value` aceita texto entre aspas, número, `{outro_campo}`, `today()`, `now()` e `time()`. Só campo vazio é preenchido; `fill-overwrite` troca o valor que já existe. Abrir um registro gravado não muda nada.

## [5.287.1] — 2026-11-10

### Correções

- **App gerado:** em app instalado em subpasta (hospedagem cPanel, como `public_html/app/public`), **Perfil** e **Trocar unidade** no menu do usuário e os links das mensagens no topo abriam "404 Not Found". Agora abrem a tela, também nos apps já instalados depois de atualizar o framework.

## [5.287.0] — 2026-11-10

### Novidades

- **Combo:** `image-column` no `<mad-dbcombo-field>`, `<mad-dbunique-search-field>` e `<mad-dbmulti-search-field>` mostra a imagem de cada registro (o logo do banco) pequena antes do texto, na lista, na busca e no valor escolhido. Vale o arquivo de um campo de Imagem, um arquivo do app ou um endereço https://.
- **Combo:** `:images` no `<mad-select-field>` dá uma imagem a cada item fixo (`:images="['itau' => 'https://…/itau.png']"`), ou a chave `image` na lista de itens. Item sem imagem fica só com o texto.

## [5.286.3] — 2026-11-09

### Melhorias

- **Desempenho:** o app passa a funcionar com o cache de configuração do Laravel (`php artisan optimize`), o que deixa cada tela mais rápida. Antes, com o cache ligado, a atualização do banco pulava as tabelas dos modelos de dados, o token fixo do instalador era ignorado e o app saía do quadro de prévia do Teste Online. Instalar pelo `/install` com o cache ligado também passa a usar o banco novo na hora.

## [5.286.2] — 2026-11-09

### Melhorias

- **Permissões:** telas abrem bem mais rápido para quem está em muitos grupos ou perfis. As permissões do usuário são lidas de uma vez e reaproveitadas durante a requisição, em vez de consultadas de novo a cada verificação.

## [5.286.1] — 2026-11-09

### Correções

- **Upload:** num `<mad-detail-form>`, o `<mad-file-field>` com `public` gravava o arquivo da linha na pasta privada, sem endereço fixo e sem aviso, e aceitava qualquer tipo. Agora a linha grava como o campo do formulário: imagem e PDF na pasta pública, com endereço fixo, e outro tipo é recusado no Salvar com a mesma mensagem. Os Tipos aceitos e o Tamanho máximo do campo também passam a valer na linha.

## [5.286.0] — 2026-11-09

### Correções

- **Cobrança:** quem criava a conta pelo cadastro do site não conseguia pagar a primeira fatura: o Pix e o boleto davam "Não conseguimos gerar a cobrança", mesmo depois de preencher Minha conta › Dados de cobrança. Agora a tela de pagamento pede ali mesmo o que falta (CPF ou CNPJ e, no boleto, o endereço), guarda nos dados de cobrança e já mostra o Pix ou o boleto.
- **Cobrança:** o formulário de cartão do Mercado Pago não aparecia e a tela dizia "Não foi possível carregar o formulário de cartão". Agora ele monta assim que o Mercado Pago carrega.
- **Cobrança:** quando o provedor recusa a cobrança, a tela mostra o motivo que ele deu (por exemplo, e-mail não aceito) em vez de "Tente de novo em instantes".

### Melhorias

- **Cobrança:** a tela de pagamento abre no Pix. O cartão só vem primeiro quando há um cartão salvo que o provedor cobra sem pedir o código de segurança.

## [5.285.1] — 2026-11-09

### Correções

- **Formulários:** ao editar uma linha de um `<mad-detail-form>`, os campos `<mad-dbunique-search-field>`, `<mad-dbmulti-search-field>` e `<mad-seek>` mostravam só o código do registro escolhido (por exemplo, "1619"). Agora mostram o texto do `display`, como na listagem, e salvar sem mexer mantém o mesmo registro.

## [5.285.0] — 2026-11-09

### Novidades

- **Tema:** o tema e o logo do projeto chegam ao app pela aba **Código Fonte** da Central de Comando, sem SSH e sem publicar o projeto inteiro: depois de **Aplicar**, basta recarregar a página. Imagem trocada à mão no servidor é mantida.

## [5.284.1] — 2026-11-09

### Correções

- **Rotas:** item do menu (como o **Perfil**) que abria "404 Not Found" depois de atualizar o app numa hospedagem que guarda o cache de rotas (`php artisan route:cache`, comum no cPanel) volta a abrir: o cache mais velho que as rotas do app ou que o framework é descartado sozinho.
- **App gerado:** tela que o endereço conhece mas não consegue carregar (arquivo ausente ou com outro nome) mostra a tela de erro com o **Código do erro**, e o motivo fica no log. Antes aparecia "404 Not Found" sem nenhum registro.

## [5.284.0] — 2026-11-09

### Novidades

- **Telas de erro:** com o MadTrace ligado, o **Código do erro** que a tela "Algo deu errado nesta tela" mostra também vai no evento do MadTrace, e o suporte acha a ocorrência colando o código na busca de Issues. O evento é criado mesmo quando a tela trata o erro sozinha. Sem o MadTrace, o código continua na tela e no log do app, e o que o usuário vê não muda.

## [5.283.0] — 2026-11-09

### Melhorias

- **MadTrace:** a consulta automática do sino de notificações e a autorização do chat e das notificações em tempo real não contam mais como medição de desempenho. Elas se repetem sozinhas enquanto a tela fica aberta e chegavam a um terço dos eventos do mês, gastando a cota sem mostrar nada útil. Um erro nessas chamadas continua aparecendo no MadTrace.

## [5.282.0] — 2026-11-09

### Novidades

- **Upload:** `<mad-file-field>`, `<mad-image-field>`, `<mad-avatar-field>` e `<mad-multi-file-field>` ganham `image-max-dimension` (maior lado, em pixels) e `image-quality` (1 a 100) para reduzir a foto antes de gravar. Mantém a proporção, não amplia e a original grande não fica guardada. Vale para JPEG, PNG e WebP com `storage="disk"`; GIF, SVG e imagem animada não são alterados. Sem as props nada muda.
- **Upload:** o comando `php artisan mad:uploads:prune-empty` lista as pastas vazias de arquivo público que sobraram de exclusões antigas e, com `--delete`, remove.

### Correções

- **Upload:** ao excluir ou trocar um arquivo de um campo com `public`, a pasta de nome aleatório que guardava o arquivo agora sai junto. Antes ela ficava vazia no armazenamento.

## [5.281.0] — 2026-11-09

### Novidades

- **Formulários:** `label-position="top"` no `<mad-switch-field>` põe o texto acima da chave, como o rótulo dos outros campos, com o mesmo asterisco de obrigatório, dica e mensagem de erro. Sem a prop nada muda.
- **Formulários:** `switch-label-position="top"` no `<mad-form>` faz o mesmo em todos os switches do formulário, sem escrever em cada um. O switch com `label-position="right"` mantém a posição dele.

## [5.280.1] — 2026-11-09

### Correções

- **Permissões:** tela sem acesso chamada por uma requisição que espera JSON agora responde "sem acesso" (403) em vez de erro 500.

## [5.280.0] — 2026-11-08

### Melhorias

- **Permissões:** a aba de telas do cadastro de Perfis explica que a tela marcada com ações vale sobre os grupos e módulos do perfil.

### Correções

- **Permissões:** no perfil que tem um módulo inteiro e também uma tela desse módulo com ações marcadas (só Visualizar, por exemplo), agora valem as ações da tela. Antes o módulo liberava tudo e a restrição da tela não valia.
- **Permissões:** um botão de salvar desenhado fora de um formulário agora some (ou fica cinza) para quem não pode Incluir nem Editar na tela. Antes ele aparecia para quem só podia visualizar.

### Atenção

- **Permissões:** a tela marcada no perfil passa a valer sobre o módulo: nela o perfil fica só com as ações marcadas, inclusive as ações próprias da tela. Confira os perfis antes de atualizar. Para liberar tudo numa tela, deixe-a sem ações marcadas no perfil.

## [5.279.1] — 2026-11-08

### Correções

- **Permissões:** reforço na verificação das ações de tela.

## [5.279.0] — 2026-11-08

### Novidades

- **Botão:** o link externo agora aceita `{campo}` com os valores do registro, já codificados para URL, como em `href="https://www.google.com/maps/search/?api=1&query={lat},{lon}"`. E `target="_blank"` abre o link em outra aba. Vale também para `<mad-dropdown-item>`.

## [5.278.1] — 2026-11-08

### Correções

- **Rotas:** o endereço da tela só executa ações públicas. Antes, `/app/Tela/metodo` também rodava método protegido ou interno da tela, sem nenhum botão apontando para ele.

### Atenção

- **Rotas:** método `protected` ou `private` deixa de abrir pela URL e responde 404. Se algum link, botão ou integração chama esse método pelo endereço, declare-o como `public`.

## [5.278.0] — 2026-11-08

### Novidades

- **Campos:** o campo numérico (`<mad-numeric-field>`) ganha `fill-direction="right"`: a vírgula aparece enquanto digita, como na edição inline (12345 vira 123,45). Sem a opção, nada muda: quem digita 10 continua gravando 10,00.

### Correções

- **Campos:** no campo de moeda em modo Direita, colar um valor empurrava os dígitos: 12,5 virava 1,25. Agora o valor colado entra como está. Também dá para tirar o sinal de negativo digitando o `-` de novo.

## [5.277.1] — 2026-11-08

### Correções

- **App gerado:** na Central de Comando, aplicar os arquivos de **Código Fonte** falhava com "Itens não encontrados na cache" depois de atualizar o status ou abrir a tela em outra aba. Agora funciona de primeira.


## [5.277.0] — 2026-11-08

### Novidades

- **Logs:** o **Log de SQL** agora liga sem o MadTrace, pela opção **Log de SQL** em Propriedades do projeto → Logs, no MadBuilder, ou com `MAD_SQL_LOG=true` no `.env`. Grava só INSERT, UPDATE e DELETE, como antes. Quem já usa `MADTRACE_SQL_LOG` com o MadTrace ligado não precisa mudar nada.

## [5.276.4] — 2026-11-08

### Correções

- **Tema:** no layout ERP com cor própria de área de trabalho, a área abaixo do conteúdo em página curta ficava preta no modo escuro. Agora usa a cor escolhida. Republique o projeto para aplicar.


## [5.276.3] — 2026-11-08

### Correções

- **Tema:** no layout ERP, as cores do tema para a barra superior e o submenu lateral (fundo, texto, hover e item selecionado) não eram aplicadas. Agora valem no claro e no escuro. Republique o projeto para aplicar.

## [5.276.2] — 2026-11-08

### Correções

- **`<mad-agenda>`:** o selo de status cobria a segunda linha do cartão no dia. Agora ele fica na linha da hora; sem espaço, desce para o rodapé do cartão ou vira uma bolinha com o texto na dica.
- **`<mad-agenda>`:** com `slot-minutes="15"` a grade seguia desenhando de 30 em 30 minutos. Agora as linhas acompanham o `slot-minutes`, com a linha de hora mais forte.
- **`<mad-agenda>`:** no celular, o contador saía cortado ("atendimen."). Agora a palavra aparece inteira, abaixo do título quando não cabe no canto.
- **`<mad-agenda>`:** com `slot-click-target="Tela::onCreate"`, clicar num horário livre dava tela de erro e o formulário não recebia o horário. Agora o método recebe `start`, `end`, `date`, `time` e `resource` por nome.
- **Telas:** chamar uma ação que a tela não tem, como `Mad.exec('Tela@metodoQueNaoExiste')`, respondia como se tivesse dado certo e desenhava a tela. Agora volta "Ação não encontrada".
- **Assinatura:** com o pagamento online desligado, os avisos de limite terminavam numa tela que só dizia que a cobrança fica com a empresa. Agora Minha conta › Assinatura mostra os planos à venda e o contato de suporte da Cobrança, e o aviso de tela bloqueada já traz os botões de e-mail e WhatsApp.

## [5.276.1] — 2026-11-08

### Correções

- **Permissões:** um perfil sem **Incluir** e sem **Editar** numa tela ainda conseguia salvar por fora do formulário, pela ação da tela chamada direto. Agora salvar segue a regra do perfil por qualquer caminho: cadastro novo pede **Incluir**, registro aberto pede **Editar**.
- **Permissões:** o botão com `navigate` para uma tela de consulta (que não salva nada) ficava cinza com "Sem permissão para incluir" para quem só pode visualizar. Agora ele abre quando o perfil tem a tela.
- **Agenda:** no celular, a palavra do contador no canto sumia quando era longa ("7" no lugar de "7 atendimentos"). Agora ela aparece abreviada com ponto ("atendimen.") e a frase inteira fica na dica.
- **Agenda:** um atendimento curto (10 min) ficava coberto pelo atendimento seguinte, e um bloqueio curto (pausa de 10 min) cortava o rótulo. Agora os dois cartões ficam lado a lado com o nome inteiro, e o bloqueio mostra o rótulo numa linha só.
- **Senha:** o botão da página de definir senha dizia "Enviar". Agora diz "Definir senha" para quem chega pelo convite e "Salvar nova senha" para quem pediu para trocar.

### Atenção

- **Permissões:** `@canAccess('Tela', 'onSave')` passa a esconder o botão de quem não pode incluir nem editar na tela. Para o botão **Novo**, use `@canAccess('Tela', 'insert')`. `#[MadPermission]` em cima do `onSave` não cria uma permissão própria; se o envio precisa de permissão à parte (emitir, registrar), use um método próprio no `<mad-form submit="...">`.

## [5.276.0] — 2026-11-07

### Novidades

- **Agenda:** `event-label` troca a palavra do contador da `<mad-agenda>`: `event-label="atendimento|atendimentos"` mostra "15 atendimentos" no lugar de "15 eventos".

### Melhorias

- **Agenda:** a data e o recurso da barra usam o campo de data e o combo do framework, com o mesmo visual dos formulários, teclado e tema escuro.
- **Agenda:** com vários horários ao mesmo tempo, os cartões estreitos mostram a hora, o primeiro nome e o status como bolinha. Quando nem isso cabe, aparece "+N", que abre a lista do horário. Nenhum nome ou selo sai cortado no meio.

## [5.275.0] — 2026-11-07

### Novidades

- **Agenda:** nova tag `<mad-agenda>`: grade de horários com uma coluna por profissional, sala ou recurso, visões Dia, Semana e Mês, cartões com cor, status e etiquetas, linha do agora, expediente e bloqueios sombreados e % de ocupação de cada recurso.
- **Agenda:** arrastar para remarcar e esticar pela borda, com a tela conferindo no servidor (`on-move`, `on-resize`). Se a tela recusar, o horário volta ao lugar e aparece o motivo.
- **Agenda:** os dados vêm de um método da tela (`source-method`) ou direto do model (`model`, `resource-model` e campos); clique num horário livre (`on-slot-click`) ou no evento (`on-event-click`) chama a tela. No celular mostra um recurso por vez, sem rolagem para o lado.

## [5.274.0] — 2026-11-06

### Novidades

- **Layout:** a tela aberta em modal pode ser arrastada pelo cabeçalho, para o usuário ver o que está atrás. Ligue com `protected static bool $draggable = true;` na tela ou `draggable` no `<mad-modal>`. A janela não sai da área visível, volta ao centro ao reabrir e no celular fica fixa.

## [5.273.2] — 2026-11-06

### Correções

- **Formulário:** um campo com largura fixa maior que o espaço da janela (por exemplo `width="800px"` num modal de 800px) passava da borda, levava os outros campos da linha junto e o modal ganhava rolagem para o lado. Agora o campo encolhe para caber e a linha fica do tamanho da janela.

## [5.273.1] — 2026-11-06

### Correções

- **App gerado:** no app em servidor próprio atualizado pelo card "Mad Framework" da Central de Comando, o CSS e o JavaScript das telas continuavam os da instalação, e correções visuais não apareciam. Agora o app atualiza esses arquivos sozinho no primeiro acesso.
- **Listagem (grid):** na coluna com `transform="icon"`, alguns navegadores (Firefox antes da versão 121, Safari antes da 15.4) mostravam o ícone e o nome ao lado. Agora a célula mostra só o ícone em todos, e o nome continua na dica.

## [5.273.0] — 2026-11-06

### Novidades

- **Formulário:** novo ajuste do espaço vertical entre as linhas de campos, separado do espaço entre as colunas. `<mad-form row-gap="24">` vale para a tela inteira e `<mad-form-grid row-gap="24">` para uma linha (acima dela e entre os campos que quebram para baixo). Número puro vale px.
- **Tema:** a variável `--mad-form-row-gap` define esse espaço para o app inteiro. A tela e a linha que tiverem o seu valor vencem o tema. Sem nenhum ajuste, os formulários ficam como estavam.

## [5.272.0] — 2026-11-06

### Novidades

- **Empresas:** a empresa nova já nasce com a unidade principal, que leva o nome da empresa e usa a licença dela. Para cadastrar só a empresa, desligue "Criar a unidade principal" antes de salvar. A empresa já cadastrada que ainda não tem unidade mostra a mesma opção ao abrir. No modo de banco dedicado a opção não aparece: a unidade continua sendo criada depois de provisionar o banco.

### Correções

- **Empresas e Unidades:** no cadastro novo, o "Ativo" da licença abria desligado, e salvar sem ligá-lo gravava a licença inativa: os usuários da unidade entravam sem nenhum módulo do plano. Agora o "Ativo" da licença abre ligado.

## [5.271.0] — 2026-11-06

### Novidades

- **Separador:** o texto do `<mad-separator label="…">` agora pode ser formatado: `label-weight="bold"` (negrito), `label-italic` (itálico), `label-underline` (sublinhado), `label-size` (tamanho), `label-color` (cor do texto), `label-uppercase` (caixa alta) e `label-letter-spacing` (espaçamento entre letras). São os mesmos nomes do estilo do rótulo dos campos; número puro vale px. Sem esses atributos o separador fica igual ao de antes, e a linha não muda.

## [5.270.0] — 2026-11-06

### Novidades

- **Listagem (grid):** novo transformador Ícone para a coluna que guarda o nome de um ícone (o que o campo de ícone grava, como `truck` ou `tabler:truck`). `<mad-col transform="icon">` desenha o ícone no lugar do nome, e `transform="icon-label"` mostra o ícone com o nome ao lado.
- **Listagem (grid):** na coluna com ícone, valor vazio deixa a célula vazia e um nome que não existe aparece como texto. Excel, CSV e PDF levam o nome do ícone.

## [5.269.0] — 2026-11-06

### Correções

- **Unidades:** cadastrar uma unidade nova numa empresa que já tem licença criava uma licença vazia só para a unidade, e a filial ficava "Sem plano" em vez de usar o plano da empresa. Agora a unidade nova herda a licença da empresa e só ganha licença própria quando você clica em "Definir licença própria".
- **Unidades:** escolher a empresa na tela da unidade não mudava nada, e a seção de licença dava a entender que plano, validade e contratante precisavam ser preenchidos. Agora, se a empresa tem licença, a tela mostra só "Herdada da empresa" com a validade; se não tem, avisa e deixa preencher o contrato só para aquela unidade.
- **Formulários:** um `<mad-switch-field>` com `value-on="Y"` ligado aparecia desligado quando a tela se redesenhava depois de uma ação, e salvar em seguida gravava o valor desligado. Agora o switch mantém o estado.

## [5.268.1] — 2026-11-05

### Correções

- **Rotas:** com o app numa subpasta da hospedagem (por exemplo, `public_html/app`), o endereço depois de instalar ou de entrar não repete mais a pasta (`/app/public/app/public/app/login`). Quem abria e caía numa página não encontrada agora vê o login ou a tela inicial.
- **App gerado:** o `.htaccess` da raiz do projeto não entra mais em loop de redirecionamento nas hospedagens que aplicam as regras da pasta de cima também à pasta `public/`. O `.env`, o `storage/` e o `vendor/` continuam fora do alcance do navegador.

### Atenção

- **App gerado:** a correção do loop vem no `.htaccess` da raiz, que a atualização do framework não troca. Em app já publicado com o problema, substitua esse arquivo pelo do app baixado de novo.

## [5.268.0] — 2026-11-05

### Novidades

- **Campos:** máscaras novas `placa_antiga` (ABC-1234) e `placa_mercosul` (ABC-1D23), para o campo que aceita só um dos padrões.
- **Campos:** ao salvar, a placa fora do padrão da máscara (pela metade, por exemplo) é recusada com uma mensagem que mostra o formato certo.

### Correções

- **Campos:** a máscara `placa` aceita a placa antiga (ABC-1234) e a Mercosul (ABC-1D23), com hífen ou espaço, e põe as letras em maiúscula. Antes a letra da Mercosul sumia e ficava "ABC-123". O valor salvo leva o hífen.

### Atenção

- **Campos:** uma placa Mercosul gravada pela metade antes desta versão ("ABC-123") passa a ser recusada quando o registro é salvo de novo. Corrija a placa no campo.

## [5.267.0] — 2026-11-05

### Novidades

- **Relatórios:** `<mad-grid window-rows="0">` faz o relatório grande daquela tela abrir inteiro de uma vez, sem carregar o resto conforme você rola. Com um número (`window-rows="500"`, mínimo 100), define quantas linhas cada parte traz.
- **Download de arquivos:** `mad_download_url($caminho, 'nota.xml', attachment: true)` entrega o XML da nota fiscal (e SVG ou HTML) para baixar, sem rota própria. O arquivo sempre baixa e nunca abre na tela do app. Sem o `attachment: true`, esses tipos continuam recusados, e arquivos de programa (.php, .sh, .env…) nunca são servidos.
- **Modelo de dados:** novo cast `Mad\Database\Casts\MadJson` para coluna `json`/`jsonb`: no código a coluna é lida como array e gravada como JSON, e formulário, listagem e API continuam mostrando o texto gravado.

### Correções

- **Unidades da empresa:** plano com o "Limite de unidades" vazio (ou 0) agora é sem limite: o administrador do cliente vê "Unidades da empresa" e abre quantas filiais precisar. Antes o campo vazio valia uma unidade só, e o cliente do plano ilimitado não via a tela. O selo da tela mostra "Unidades: N (sem limite)".
- **Relatórios:** relatório sem paginação com mais de 300 linhas, que abre com as primeiras e carrega o resto conforme você rola, mostrava a faixa da quebra com o texto da máscara ("Produto: {produto->nome}") e subtotais 0,00 em grupos com valor; o total geral do rodapé também podia sair zerado. Agora rótulo, subtotais e rodapé saem iguais aos do relatório menor.
- **Avatar do usuário:** o texto entre parênteses no nome não entra mais nas iniciais. "Juliana (vendedora e caixa)" aparece como "J" no topo, e não "JC"; "Marcos Lima (dono)" aparece como "ML". O chat e a caixa de mensagens seguem a mesma regra.
- **Avatar (`<mad-avatar>`):** a tag sem conteúdo, como `<mad-avatar name="Ana Souza" />`, mostrava o círculo vazio. Agora mostra as iniciais, e o texto entre parênteses no nome não entra nelas ("Ana Souza (RH)" sai "AS").
- **Organograma:** o cartão sem foto também deixa de fora o texto entre parênteses nas iniciais ("Bruno Lima (gerente comercial)" sai "BL"). Topo do app, chat, caixa de mensagens, `<mad-avatar>` e organograma seguem a mesma regra.
- **Ações pela URL:** uma ação de tela chamada direto pelo endereço que responde com redirecionamento, como o "Sair" do menu lateral, deixava um recurso interno de saída aberto a cada chamada. Agora ele é fechado também nesse caso, e a resposta segue igual.

### Atenção

- **Planos:** na atualização, os planos que já existiam com o "Limite de unidades" vazio ou 0 passam a mostrar 1, que é o limite que eles já tinham; nada muda para os clientes. Para tornar um desses planos ilimitado, abra o plano em Planos, apague o valor do campo e salve.

## [5.266.0] — 2026-11-05

### Correções

- **Permissões:** um botão novo numa tela que já existia ficava liberado para todo perfil até alguém refazer as permissões, mesmo para quem tem a tela restrita. Agora ele nasce negado para esses perfis.
- **Permissões:** atualizar o app passa a trazer para Perfis e Grupos a caixinha de cada botão novo das telas, para você poder liberá-lo.

### Atenção

- **Permissões:** quem tem alguma ação desmarcada numa tela deixa de ver (ou vê cinza) os botões que a tela ganhou depois da última atualização de permissões. Para liberar, rode **Permissões de acesso** na Central de Comando e marque a ação no perfil. Perfil com a tela toda liberada não muda.

## [5.265.1] — 2026-11-04

### Correções

- **App gerado:** os números que você põe sobre os prints no Studio agora aparecem na imagem, na página da Ajuda e na cortina do **?**, e acompanham a imagem quando a tela encolhe.
- **Layout:** tela aberta em gaveta ou janela (como o **Novo** de uma listagem) ganha o **?** no cabeçalho dela; com a gaveta fechada, o **?** do topo mostra a ajuda da tela de trás.
- **App gerado:** na Central de Comando, o contador da aba **Manual** zera junto com os cartões depois de **Puxar manual**.

## [5.265.0] — 2026-11-04

### Novidades

- **App gerado:** a busca rápida (⌘K) também procura no manual do sistema: as páginas que casam o termo aparecem no grupo **Ajuda** e abrem direto na página.
- **App gerado:** o Copilot responde perguntas de uso ("como cadastro…", "onde fica…") lendo o manual publicado, e termina a resposta com o link da página. Usa a IA que o Copilot já tem configurada.

## [5.264.0] — 2026-11-04

### Novidades

- **App gerado:** nova tela **Ajuda** (`/app/ajuda`) com o manual do sistema publicado no MadBuilder: páginas por seção, busca no texto, sumário de cada página e imagens. Todo usuário logado vê o manual inteiro; quem não entrou vai para o login.
- **Layout:** botão **?** no cabeçalho de cada tela e na barra do topo abre, numa cortina lateral, a ajuda daquela tela. Tela sem página mostra o link para a Ajuda completa. Os botões só aparecem quando o app tem manual.
- **App gerado:** a Central de Comando ganha a aba **Manual**: mostra o que está no app, o que foi publicado no MadBuilder e o que muda, com "Ver diff", **Puxar manual (com backup)** e **Desfazer último lote**, sem refazer o app. O lote aparece no Histórico.

### Atenção

- **App gerado:** o texto do manual não aceita HTML: uma tag escrita na página aparece como texto, e link `javascript:` não funciona. Use Markdown e os destaques `> **Dica:**`, `> **Atenção:**` e `> **Nota:**`.

## [5.263.2] — 2026-11-04

### Correções

- **Instalação:** com o app numa subpasta (`dominio.com/sistema/public`), comum em hospedagem com cPanel, a tela de instalação abria, mas o envio dos dados dava a página 404 da hospedagem. Agora o instalador envia para o endereço do app, e o endereço sugerido para o app já vem com a subpasta.

### Melhorias

- **Instalação:** o projeto enviado inteiro para a hospedagem (por exemplo, para `public_html`) ganha um `.htaccess` na raiz que leva o visitante para `public/` e deixa o `.env` e as pastas internas fora do alcance do navegador. A lista de requisitos passa a conferir também se `bootstrap/cache/` aceita gravação.

## [5.263.1] — 2026-11-04

### Correções

- **Listagens:** no formato de data da coluna, o dia da semana e o mês saíam em inglês (`D, d/m/Y` mostrava "Wed, 04/11/2026"). Agora `D`, `l`, `M` e `F` seguem o idioma do app ("Qua, 04/11/2026" em português), também no rótulo do filtro e no Excel, CSV e PDF exportados.

## [5.263.0] — 2026-11-04

### Novidades

- **Formulário:** o modelo de importação de dados ganha a coluna "Chave" no mapeamento e a opção "Se a linha já existir": pular ou atualizar. Reimportar o mesmo arquivo não duplica mais, e o resultado conta as linhas puladas e atualizadas.

### Correções

- **Formulário:** no modelo de importação, escolher a tabela numa linha nova do mapeamento apagava o "Campo destino" das linhas de cima e o modelo salvava só a última coluna. Agora cada linha guarda o seu campo.
- **Permissões:** em app com várias empresas, as linhas importadas entravam sem empresa e ninguém as via. Agora entram na empresa de quem importa; sem empresa ativa, a importação é recusada com aviso.
- **Formulário:** a importação aceitava CPF/CNPJ inválido e gravava com máscara. Agora confere o dígito, recusa a linha inválida e grava só os números; o modelo CSV traz exemplos que combinam com cada coluna.
- **Permissões:** o detalhe de uma importação passa a abrir pelo histórico do modelo, e excluir o modelo apaga o histórico dele.
- **Permissões:** "Grupos com acesso" do modelo de importação agora vale também para o grupo que vem do perfil do usuário, e a tela "Usar modelo" abre para quem tem acesso ao modelo, inclusive pelo endereço direto.
- **Formulário:** sem coluna "Chave" no modelo, o resultado da importação avisa que importar o mesmo arquivo de novo cria linhas repetidas.

## [5.262.3] — 2026-11-04

### Correções

- **Permissões:** no modelo de importação de dados, "Usuários com acesso" reabria vazio e salvar sem mexer tirava o acesso de todos. Agora reabre com os usuários marcados e salvar mantém os vínculos.
- **Permissões:** criar um modelo de importação novo no PostgreSQL dava "valor fora do formato esperado". Agora o modelo é salvo e guarda quem o criou.

## [5.262.2] — 2026-11-04

### Correções

- **Permissões:** em Perfis da empresa, salvar com vários grupos ou telas marcados gravava só o primeiro de cada lista. Agora grava todos, e reabrir o perfil mostra o que foi marcado.
- **Permissões:** no modelo de importação de dados, "Grupos com acesso" e "Usuários com acesso" também gravavam só o primeiro marcado. Agora gravam todos.

## [5.262.1] — 2026-11-04

### Correções

- **Permissões:** em Perfis da empresa, "Criar a partir deste" dava "Erro do servidor 500 — Perfil não encontrado nesta empresa". Agora abre um perfil novo com o nome sugerido e as permissões do modelo, gravado só no Salvar. Perfil de outra empresa mostra um aviso na cortina em vez do erro.

## [5.262.0] — 2026-11-04

### Novidades

- **Botões:** `<mad-btn>` ganha `disabled-hint`. Com `disabled`, o botão fica desabilitado mostrando a dica do porquê ao passar o mouse, no foco e no toque.

### Correções

- **Campos:** num campo de dinheiro com 0,00, clicar nele depois de chegar pelo Tab e digitar devolvia 0,00 (o frete digitado sumia e a venda salvava sem frete). Agora o que se digita substitui o zero. Vale também nas colunas de dinheiro de listas de itens.
- **Combo:** com `display="{codigo} · {nome}"` e o código vazio, a opção aparecia "· Camiseta". Agora o separador some junto com o valor vazio: só o nome, só o código ou os dois, como antes. Vale para busca, auto-preenchimento e o filtro da listagem.
- **Permissões:** em Unidades da empresa, no limite do plano o botão "Nova unidade" segue ativo e só ao salvar aparecia "Erro — Limite de 2 unidade(s) atingido". Agora o botão fica desabilitado com a dica do limite e do que fazer (mudar de plano ou desativar uma unidade), e a tentativa direta mostra o mesmo aviso.
- **Correio:** com o envio de e-mails desligado, o cadastro de usuário dizia "Convite enviado" sem enviar nada. Agora diz que o usuário foi salvo, que o convite não saiu e como entregar o acesso (Copiar link de convite ou Reenviar convite com o e-mail ligado).
- **Layout:** quando o servidor derrubava o carregamento do script do menu, a tela abria sem menu e sem abas. Agora o menu tenta carregar de novo sozinho.

## [5.261.3] — 2026-11-03

### Correções

- **Combo dependente:** no cadastro em cascata em que só o último nível é gravado (Grupo → Subgrupo → Divisão, com Grupo e Subgrupo só para filtrar), a edição abria os três combos em "Registro atual (fora da sua lista)" e o Salvar dava erro. Agora cada combo abre no grupo e no subgrupo do registro, com a lista já filtrada, e o Salvar grava só a Divisão. Vale também quando o combo de filtro aponta para o nome (`divisao->subgrupo->grupo->nome`) em vez do id.
- **Display no formulário:** o campo de exibição com caminho de relação (`divisao->subgrupo->grupo->nome`) mostrava sempre "—". Agora mostra o valor do registro aberto.

## [5.261.2] — 2026-11-03

### Correções

- **`<mad-pivot-table>`:** sem `database` na tag (como o Studio grava quando o banco é o principal do projeto), a tabela dinâmica consultava o banco padrão do app, e não o do modelo de dados. Com o modelo de dados num banco próprio, a tela mostrava "Não foi possível carregar os dados". Agora ela consulta o banco do modelo de dados, e o `database` escrito na tag continua valendo.
- **`<mad-db-blocks>`, `<mad-comments>` e `<mad-attachments>`:** com o modelo de dados num banco próprio, um erro no meio da gravação de um item (por exemplo, ao enviar vários arquivos de uma vez) deixava parte dele gravada. Agora a gravação inteira é desfeita.

## [5.261.1] — 2026-11-03

### Correções

- **Combos no celular:** tocar num combo subia o teclado e a lista ficava escondida atrás dele, como se o campo fosse de digitar (Android, no navegador e em app com WebView). Agora a lista abre sem o teclado e um toque escolhe. Para filtrar, toque na busca: a lista fica logo acima ou abaixo do campo, à vista com o teclado aberto.

## [5.261.0] — 2026-11-03

### Melhorias

- **Primeira carga:** o app abre mais rápido. O conteúdo da tela é pedido junto com o resto da página, e editor de texto, calendário, gráficos, gantt, planilha, conciliação, organograma e PDV só são baixados na tela que os usa. O portal do cliente deixou de baixar uns 25 arquivos que nunca usava.
- **Portal e telas sem IA:** quem não tem o Copilot, a Central de Comando ou o chat ligados não baixa mais os arquivos deles.

### Correções

- **Minha conta › Assinatura:** com a cobrança desligada, o teste grátis que já acabou dizia "termina em 0 dias" com a data de ontem. Agora diz "Seu teste grátis terminou", e o acesso segue a mesma data.
- **Minha conta › Assinatura:** o dono da plataforma recebia "Você não tem acesso a esta tela". Agora a tela abre e mostra o aviso da cobrança desligada, com o botão Configurações da cobrança e o atalho para as assinaturas das empresas.
- **Tela fora do plano:** a dona da empresa lia "peça a liberação a quem administra o sistema". Agora a tela diz que o módulo não está no plano, com Ver planos (ou o contato de quem vende, se a cobrança estiver desligada). A equipe é orientada a falar com o administrador da empresa.
- **Assinatura em teste:** o texto "Todos os módulos liberados até…" virou "Teste grátis até…", sem prometer módulos que o plano não inclui.
- **Pagamento, Faturas e Dados de cobrança:** abertos pelo endereço com a cobrança desligada, diziam "peça a liberação a quem administra o sistema". Agora explicam que o pagamento online está desligado e levam à Assinatura.
- **`<mad-pdv>`:** a data e a hora do caixa seguiam o idioma do navegador. Agora seguem o idioma do app.
- **Redefinir senha:** a tela pedia "seu usuário" acima de um campo de e-mail. Agora pede o e-mail, nos quatro idiomas.
- **Contato de suporte:** o WhatsApp de suporte de fora do Brasil (EUA/Canadá, Portugal, Espanha) aparece formatado. Os exemplos das Configurações da cobrança seguem o idioma do app.

## [5.260.0] — 2026-11-03

### Novidades

- **Unidades:** o cadastro de Unidades ganha o campo "Fuso horário". O horário de acesso dos usuários da unidade passa a valer nesse fuso, e a tela de usuários diz "Horários no fuso desta unidade". Vazio, vale o fuso do sistema, como antes. App que guarda o fuso da empresa em tabela própria pode informá-lo com `AccessScheduleService::resolveTimezoneUsing(fn (int $unitId) => …)`.
- **Login:** o link de uma tela pública na tela de login (`$loginLink`) pode aparecer só quando fizer sentido: declare `public static function loginLinkVisible(): bool` na tela, por exemplo para mostrar "Experimente a demonstração" só com a demonstração ligada.

### Correções

- **Horário de acesso:** numa empresa em outro fuso que o do sistema (ex.: New York num sistema em Denver), o horário de acesso valia no fuso do sistema e a tela dizia "Horários no fuso do sistema". Agora, com o fuso preenchido na unidade, vale o da unidade, também no login, na API e no aviso de horário encerrado.
- **Minha conta:** com a cobrança desligada, a dona da empresa via as abas Faturas, Pagamento e Dados de cobrança, que davam "sem acesso", e a Assinatura em teste grátis ou vencida dizia "Escolha um plano" sem botão nenhum. Agora só aparecem Perfil e Assinatura; a empresa lê "Fale com <nome do sistema> para escolher um plano" com o e-mail e o WhatsApp de suporte das configurações da cobrança, e o dono da plataforma vê o aviso "Cobrança desligada" com o atalho para ligá-la. Com a cobrança ligada nada muda.

## [5.259.0] — 2026-11-03

### Novidades

- **Site:** `<mad-site-pricing featured-label="Best value">` troca o selo do plano em destaque, e `featured-label=""` tira o selo (o cartão continua com a borda de destaque). `hide-common-modules` omite dos cartões os módulos que todo plano tem, como Dashboard e Configurações, e deixa só o que diferencia um plano do outro.

### Correções

- **Assinatura:** pagar com cartão às vezes ficava parado em "Processando…" sem cobrar, principalmente ao tentar um segundo cartão no mesmo dia ou quando outro sistema usa a mesma conta da Stripe. Agora cada cartão é uma tentativa nova, e, se o pagamento falhar, o motivo aparece e o botão volta a "Pagar com cartão".
- **Assinatura:** "pagar com o cartão salvo" na tela de pagamento falhava na Stripe. Agora cobra o cartão salvo.
- **E-mail:** os e-mails do sistema (boas-vindas do cadastro, redefinição de senha, código de verificação e convite de usuário) saíam em português num app em inglês ou espanhol. Agora o texto padrão segue o idioma do app. App já criado recebe o texto novo ao atualizar, menos o modelo que você editou nas Preferências.
- **E-mail:** sem remetente configurado, os e-mails saíam de `nao-responda@localhost`. Agora saem de `no-reply@` com o domínio do app (`nao-responda@` em português, `no-responder@` em espanhol).
- **Topo do sistema:** as dicas dos botões do topo ("Chat interno", "Modo escuro", "Copilot IA", "Meus Dashboards", "Tema" e "Recolher menu lateral") apareciam em português num app em inglês ou espanhol. Agora seguem o idioma do app.
- **Login:** a variante de login ERP no modo escuro mantinha o fundo branco com textos claros, quase ilegíveis, e o cartão do logo no menu lateral tinha o mesmo problema. Agora o lado do formulário, os rótulos, os campos e o cartão do logo ficam escuros.
- **Caixa (PDV):** o campo de desconto e a entrada do parcelado do `<mad-pdv>` mostravam "0,00" num app em inglês. Agora o exemplo segue a moeda do app ("0.00" em dólar).
- **Site e assinatura:** os módulos de cada plano, em `<mad-site-pricing>` e na tela de escolha de plano do app, apareciam em ordem alfabética. Agora seguem a ordem dos módulos que você definiu e, sem ordem, a ordem em que entraram no plano.

### Atenção

- **Site e assinatura:** o selo do plano em destaque passa de "Mais escolhido" para "Recomendado" (em inglês, "Recommended"), no site, na tela de planos e no cadastro de planos. Para manter o texto antigo no site, use `featured-label="Mais escolhido"`.
- **Login:** a variante ERP não mostra mais "Intranet corporativa · Acesso restrito" no rodapé quando o tema não define um selo. Para mostrar um selo, preencha `login.badge` no tema do app.
- **Textos em inglês:** "E-mail" passa a ser "Email" em todas as telas do app em inglês. Teste automático que procura "E-mail" num app em inglês precisa trocar o texto.

## [5.258.0] — 2026-11-02

### Novidades

- **Site:** o cadastro do site (`<mad-site-signup-form>`) passa a levar o fuso do navegador de quem se cadastra, e o `SiteSignupCompleted` o entrega em `$event->timezone` (como `America/Chicago`). Grave na empresa nova para o horário de funcionamento e o "hoje" do painel seguirem o fuso do cliente. Fuso desconhecido ou formulário antigo chega vazio e não barra o cadastro.

### Correções

- **Topo do sistema:** a data no topo mostrava "Mon, 2 Nov" em app em inglês. Agora segue a ordem do idioma: "Mon, Nov 2" em inglês; em português e espanhol continua igual.
- **Listagem:** `@if` entre as ações da listagem (`<mad-actions>`) com parênteses na condição, como `@if (\App\Services\Account::has('inventory'))`, derrubava a tela com erro de sintaxe. Agora a condição é lida inteira, também no `@elseif`.
- **Listagem:** a edição de número na célula (`edit-type="number"`) mostrava o decimal no formato do navegador, não no do app — num app em inglês aberto num navegador em português, 5.20 aparecia "5,20". Agora usa o separador do app, aceita ponto ou vírgula na digitação, e o valor salvo continua o mesmo.

### Atenção

- **Listagem:** a célula de `edit-type="number"` passou a ser um campo de texto (teclado numérico no celular). Valor fora de `edit-min`/`edit-max` volta ao limite ao sair da célula, em vez de o navegador recusar, e as setinhas de subir e descer saem. Script próprio que procurava `input[type=number]` na listagem precisa procurar a célula pela coluna.

## [5.257.0] — 2026-11-02

### Novidades

- **Site:** `<mad-site-pricing signup-href="/join">` define para onde vai o botão de cada plano. Sem a prop, o botão leva à página de cadastro do seu site (a criada como cadastro, ou a do idioma do app: `/signup` em inglês, `/registro` em espanhol, `/cadastro` em português).

### Correções

- **Confirmação:** a caixa de confirmação de um botão (`confirm`) mostrava "Cancelar / Confirmar" em app em inglês ou espanhol. Agora os botões seguem o idioma do app, assim como os botões OK/Fechar dos avisos e Salvar/Limpar do seletor de cor.
- **Lista de itens:** a coluna `type="number"` mostrava o decimal no formato do navegador, não no do app — num app em inglês aberto num navegador em português, o custo 5.20 aparecia "5,20". Agora a célula usa o separador do app, e o valor salvo continua o mesmo. Na listagem, a edição na célula de valor (`numeric` e `money`) também passou a mostrar o número no formato do app.
- **Botões:** `:navigate="'Tela::metodo(' . $id . ')'"` saía desabilitado com "Sem acesso a esta tela", até para o administrador, e não abria. Agora abre o método com o id, respeitando a permissão da tela e do método, como `navigate="Tela::metodo({{ $id }})"`.
- **Site:** no site em inglês, o botão de cada plano em `<mad-site-pricing>` levava a `/cadastro` (página não encontrada) e "Falar com vendas" a `/contato`. Agora vão às páginas do seu site no idioma do app. O formulário de cadastro em inglês mostra "Email", e o campo invisível contra robôs dos formulários do site deixou de usar estilo no meio do HTML.

### Atenção

- **Lista de itens:** a célula da coluna `type="number"` passou a ser um campo de texto (teclado numérico no celular) em vez do campo numérico do navegador. Valor fora de `min`/`max` volta ao limite ao sair da célula, e as setinhas de subir e descer do navegador saem. Script próprio que procurava `input[type=number]` na lista precisa procurar a coluna pelo `name` do campo.

## [5.256.0] — 2026-11-02

### Novidades

- **Listagem:** a coluna pode aparecer ou sumir conforme o estado da tela: `:hidden="$that->embutida"` esconde só quando o valor é verdadeiro e o novo `:visible="…"` mostra só quando é verdadeiro — por exemplo, tirar a coluna Cliente quando a listagem já está dentro da ficha do cliente. `hidden` sem `:` continua escondendo sempre.
- **Lista de itens:** `empty-as="null"` na coluna numérica (`<mad-field-list-column type="numeric" empty-as="null">`) deixa a célula em branco chegar vazia (null) em vez de 0 — para "em branco = usar o padrão". O zero digitado continua zero e aparece como 0.

### Melhorias

- **Abas:** `<mad-tabs>` agora se anuncia como abas para leitor de tela (lista de abas, aba selecionada e o painel de cada uma), e testes automatizados acham as abas pelo papel (`getByRole('tab')`).

### Correções

- **Componentes:** texto com `&amp;`, `&quot;` ou acento escrito como entidade num atributo de `<mad-*>` (título do `<mad-page-header>`, descrição do `<mad-empty-state>`, rótulo de botão, placeholder, valor do campo) aparecia na tela como `&amp;amp;` ou `&quot;`. Agora mostra o caractere.
- **Listagem:** duas colunas com o mesmo campo (por exemplo `{id}` com `transform` diferente) não somem mais juntas — o `hide-below`, o seletor de colunas, a exportação e as visões salvas escondem só a coluna escolhida, inclusive no cartão do celular (`mobile="cards"`).
- **Campos de banco:** `<mad-dbcombo-field model="Invoice">` (e os demais campos e listas que recebem `model`) derrubava a tela com "model não encontrado" quando o framework também tem um model com esse nome. Agora acha o model do seu sistema; o aviso de erro do campo sai no idioma do app.
- **Telas:** `refreshScreen('MinhaTela')` devolvido pela própria tela não redesenhava nada (dia da agenda, botões das fichas parados). Agora a tela se redesenha na mesma resposta.
- **Cobrança:** com o Stripe, o checkout da assinatura abria com o erro "não foi possível criar a cobrança" e, no lugar do cartão, um aviso de que o formulário não carregou — ninguém conseguia pagar. Agora o checkout abre limpo, o campo do cartão aparece e o pagamento conclui. O aviso de formulário fora do ar cita só os outros meios que o seu checkout oferece.
- **Licença e cobrança em inglês:** o aviso de licença vencida, a tela de bloqueio, as assinaturas, a área do cliente e os e-mails de cobrança mostravam a data em dia/mês e valores como "US$ 39,00". Agora seguem a data e a moeda do app (`11/01/2026`, `$39.00`). Apps em português não mudam.

### Atenção

- **Listagem:** `:hidden="…"` com `:` passou a valer pelo valor. Coluna com `:hidden` cujo valor é falso, que antes ficava escondida mesmo assim, volta a aparecer; para esconder sempre, use `hidden` sem `:`.
- **Formulário:** a data de um campo sem hora lida por `MadForm::parseDate()` ou `$this->form->date()` vira texto só com o dia (`2026-11-02`, antes `2026-11-02 00:00:00`), para juntar com uma hora sem erro. Comparar, formatar, gravar no banco e o JSON não mudam. Quem montava texto contando com o `00:00:00` usa `->toDateTimeString()`.

## [5.255.2] — 2026-11-02

### Correções

- **Datas em app em inglês:** a data digitada na Lista de itens, na célula editável da listagem, no período, na planilha e nos campos do anexo trocava dia e mês (`11/02/2026` gravava 11 de fevereiro). Agora todos seguem a ordem de data do app, como o campo de data, e a dica do campo mostra o formato certo (`mm/dd/yyyy`). Apps em português não mudam.
- **Exportação da listagem em inglês:** datas sem formato definido saíam em dia/mês na planilha; agora saem em mês/dia, como na tela.

## [5.255.1] — 2026-11-02

### Correções

- **Idioma do sistema:** sistema com idioma principal inglês ou espanhol mostrava dinheiro e textos em português no que roda fora da tela (rotinas, e-mails e PDFs gerados em segundo plano), como `$ 1.234,50`. Agora segue o idioma principal do projeto: `$1,234.50`. Sistemas em português continuam iguais.

## [5.255.0] — 2026-11-02

### Novidades

- **PDV:** opção com quantidade (2× bacon): com `'max' => 3` na opção, o painel mostra um contador (− 2 +) no lugar da caixinha, o preço soma o acréscimo de cada unidade e a linha mostra "2× Bacon". O `min`/`max` do grupo passa a contar a soma das quantidades, e cada opção pode ter o seu `min`.
- **PDV:** combo com alíquota por item: a opção que é outro produto (`product_id`) paga a alíquota do produto dela, e `tax_rate` na opção escolhe outra. Com `share`, parte do preço do combo fica com a opção (Reino Unido: o "meal deal" de £8.50 com £7.00 de comida quente a 20% e £1.50 de bebida fria a 0%). O cupom e o `on-finalized` separam o imposto por alíquota, inclusive dentro do mesmo item.
- **PDV:** com `stock-field`, a opção que é outro produto também confere e baixa o estoque dele (quantidade da opção × quantidade do item), com o mesmo bloqueio de falta do produto principal. `'stock' => false` na opção desliga a baixa.

### Atenção

- **PDV:** combo com bebida ou acompanhamento de outra alíquota muda o imposto calculado: cada opção-produto agora paga a alíquota do produto dela. Para manter a do item, ponha `tax_rate` na opção com a mesma alíquota do item.
- **PDV:** se a sua tela já baixava no `on-finalized` o estoque das opções-produto, tire essa baixa ao atualizar (ou ponha `'stock' => false` na opção), senão o estoque sai em dobro.

## [5.254.0] — 2026-11-02

### Novidades

- **Moeda do sistema:** Preferências › Navegação ganhou o campo "Moeda do sistema" (dólar americano, canadense, australiano e neozelandês, libra, euro, real, peso mexicano, iene e outras). Com uma moeda escolhida, o símbolo e as casas decimais dela passam a ser o padrão do campo de dinheiro, do Display com `format="money"`, das colunas de dinheiro da listagem e da exportação para Excel, dos gráficos, dos indicadores, do kanban, da lista de itens, dos widgets do Copilot IA, dos preços dos planos no cadastro pelo site e do PDV: `$1,234.00`, `£1,234.00`, `¥1,234`. Os separadores continuam os do idioma do app. Sem moeda escolhida, nada muda.
- **Moeda do sistema:** a tela de configurações do seu próprio app também pode ler e gravar a moeda pelo código (`AppCurrency::set('USD')`, `AppCurrency::code()`, `AppCurrency::format(1234)`), e o padrão da instalação pode vir de `general.currency` no `config/mad.php`.
- **PDV:** imposto por linha com `tax-field` (a alíquota do produto): por fora ou já incluso no preço (`prices-include-tax`, com `tax-label="VAT"`), desconto da venda dividido entre os itens antes do imposto e cupom com o imposto separado por alíquota. O total é conferido de novo ao finalizar.
- **PDV:** gorjeta com `tips` e `tip-presets="15,18,20"` (percentual sobre o subtotal sem imposto, depois do desconto) ou valor digitado; entra no total a pagar e não paga imposto.
- **PDV:** opções do item com `options-field` e `on-options` (tamanho, adicionais, combos): o caixa escolhe num painel, a linha mostra as escolhas com o preço já somado e escolhas diferentes viram linhas diferentes.
- **PDV:** `on-finalized` com dois parâmetros recebe o resumo da venda: itens com imposto e opções, total do imposto, gorjeta e pagamentos.

### Atenção

- **Moeda do sistema:** o que você escreveu na tag continua valendo: `prefix="R$"` no campo de dinheiro, `format="money:US$"` no Display, `money="€"` na coluna e `currency-symbol` no PDV não seguem a moeda do sistema.

## [5.253.0] — 2026-11-02

### Novidades

- **Ações em lote:** `<mad-bulk-action preset="export">` exporta só os registros marcados, com as mesmas colunas do menu Exportar (as que a pessoa escondeu ficam de fora). O padrão é Excel; `format="csv"` ou `format="pdf"` troca o formato. Segue a permissão de exportar da tela e não mexe na seleção.
- **Ações em lote:** `<mad-bulk-action preset="duplicate">` cria uma cópia de cada registro marcado. `mark="descricao"` acrescenta " (cópia)" ao texto, `reset="codigo,status"` volta essas colunas ao valor padrão (bom para código que não pode repetir) e `with="itens"` copia junto os itens do registro. Segue a permissão de incluir; o que não pôde ser copiado continua marcado e o aviso diz por quê.
- **Ações em lote:** `<mad-bulk-action preset="routine" routine="recalcular-pedido">` roda a rotina em cada registro marcado; `mode="launch"` só lança e `mode="reverse"` desfaz, com confirmação. O botão leva o nome da rotina. Quando a rotina para num registro, o aviso mostra a mensagem dela e ele continua marcado.
- **Listagem:** com a página inteira marcada aparece "Marcar as N que batem com o filtro", que marca de uma vez todos os registros do filtro atual (até 5.000). "Desmarcar todas" desfaz.
- **Ações em lote:** lote com mais de 100 registros roda em partes, numa janela de andamento ("Excluindo 300 de 1.240…") com o botão Parar. O que já foi feito fica gravado e o que faltou continua marcado.

## [5.252.0] — 2026-11-02

### Novidades

- **Listagem:** com `remember-filters` no `<mad-grid>`, a listagem reabre (F5, menu, volta do formulário) com os filtros, a ordem e a página da última visita, e avisa "Filtros da sua última visita" ao lado dos filtros, com o botão Limpar filtros. Filtro que vem no link vence o guardado.
- **Ações em lote:** `<mad-bulk-action preset="delete">` exclui os registros marcados sem escrever código. Confirma antes, segue a permissão de excluir da tela e só alcança o que a listagem mostra; quem não pôde ser excluído (em uso por outro cadastro, por exemplo) continua marcado e o aviso diz quantos e por quê.
- **Ações em lote:** `<mad-bulk-action preset="set" field="situacao" value="inativo">` muda uma coluna de todos os marcados de uma vez. Com `ask`, abre uma janelinha com um campo só (lista do cadastro relacionado, data, número, sim/não ou as opções de `opts`) e confere o valor antes de gravar.

## [5.251.3] — 2026-11-01

### Correções

- **Multi Search:** a lista montada no Studio não aparecia no app. O campo abria vazio, sem as opções e sem os itens já escolhidos. Agora a lista aparece, inclusive quando vem de uma consulta como `:items="Grupo::pluck('nome', 'id')"`.
- **DB Multi Search e DB Unique Search:** com a tabela num banco que não é o padrão do projeto e sem `database` na tag, digitar não trazia resultado nenhum. Agora a busca procura no banco da própria tabela.
- **DB Multi Search e DB Unique Search:** com um campo de outra tabela no texto, como `display="{grupo->nome} - {nome}"`, os resultados da busca saíam sem essa parte (" - Suco"). Agora aparecem completos ("Bebidas - Suco"), e digitar o nome do grupo também acha os itens dele.
- **Select:** a lista vinda de uma consulta, como `:items="Grupo::pluck('nome', 'id')"`, deixava o combo sem opção nenhuma. Agora as opções aparecem.

## [5.251.2] — 2026-11-01

### Correções

- **App em inglês ou espanhol:** o aviso de carregamento ao abrir uma tela ou um formulário aparecia como "Aguarde..." em qualquer idioma. Agora sai no idioma do app ("Please wait...", "Espere...").
- **Gráficos e indicadores:** num app em inglês, `<mad-db-chart>` e `<mad-db-metric-card>` mostravam o dinheiro como "R$ 1.234,56" e os números com vírgula decimal quando o `format` não trazia símbolo nem separadores (`format="money"`, `format="currency"`, `numeric`, `integer`, `percent`, `abbreviate`, e o gráfico sem `format`). Agora o símbolo e os separadores seguem o idioma do app: "$1,234.56" em inglês, "$ 1.234,56" em espanhol; em português nada muda. Os formatos de data do gráfico (`date`, `month-year`, `weekday`…) também saem no idioma do app.

## [5.251.1] — 2026-11-01

### Correções

- **Formulário:** o **Calcular** (`compute`) com uma função de dois argumentos dentro de um `if`, como `if({preco} >= 100, round({preco} * 1.3, 2), {preco})`, deixava o campo sem calcular no app. Agora a conta sai certa, e `if` dentro de `if` também funciona.

## [5.251.0] — 2026-11-01

### Novidades

- **Formulário:** o `<mad-display-field>` aceita `compute`, como os campos de moeda e de número: `<mad-display-field label="Total" format="money" compute="{valor} * {quantidade}" />` mostra a conta na hora, enquanto o usuário digita, formatada em moeda (`format="money"`, `format="money:US$"`) ou como número. Funciona também dentro do `<mad-detail-form>`, lendo os campos do próprio item. O Display só mostra: o valor não é gravado.

## [5.250.2] — 2026-10-31

### Correções

- **Campos:** num app em inglês, `<mad-date-field>` e `<mad-datetime-field>` sem `display-mask` mostram mês/dia/ano (mm/dd/yyyy). Português e espanhol continuam em dia/mês/ano.
- **Campos:** a data agora é gravada com a mesma máscara que o campo mostra. Antes, um campo com `display-mask="mm/dd/yyyy"` gravava 03/04 (4 de março) como 3 de abril.
- **Traduções:** a Central de Comando (abas, console e a aba Migrations com o bloco das empresas) e o item dela no menu aparecem no idioma do app.
- **App gerado:** `php artisan mad:tenant:migrate` fala o idioma do app e, quando uma tabela compartilhada não existe no banco principal, mostra em que banco procurou.
- **Upload:** num app em inglês ou espanhol, a dica de tamanho máximo do campo de arquivo e o texto de lista vazia dos anexos saem no idioma do app.
- **Upload:** os botões do cartão do arquivo não cortam mais o rótulo ("Remove" aparecia só "R"); em cartão estreito ficam só os ícones, com o nome na dica.

## [5.250.1] — 2026-10-31

### Correções

- **Traduções:** num app em inglês ou espanhol, a dica do ícone da Central de Comando, o botão de fechar dos avisos, o botão de fixar/recolher o menu lateral e a busca do menu de módulos saem no idioma do app.
- **Traduções:** as recusas da API por token (token ausente, inválido, sem permissão, unidade ou empresa inativa) vêm no idioma do app. O campo `code` continua igual, então integrações que leem o `code` não mudam.
- **Traduções:** títulos das telas de Assinatura, Faturas, Pagamento, Planos, Pasta, Documento e Regra de Cota aparecem no idioma do app.

## [5.250.0] — 2026-10-31

### Melhorias

- **App gerado:** app em inglês ou espanhol não mostra mais textos em português: combos, upload, assinatura, imagem, datas, listas de itens, comentários, avisos e diálogos de erro saem no idioma do app. Em português nada muda.
- **Formulário:** as mensagens de validação ("campo obrigatório" e as demais) seguem o idioma do app; antes saíam sempre em português.
- **Listagem (grid):** colunas Sim/Não, `currency-usd` e colunas com `num`/`money` seguem o idioma do app: em inglês "Yes/No", "$1,234.56" e ponto decimal.
- **Detalhe:** `<mad-display-field>` com `format="money"`, `date` ou `datetime` segue o idioma do app (em inglês "$1,234.56" e mês/dia/ano).
- **Layout:** topo do sistema (data, busca, Central de Comando, menus) traduzido para inglês e espanhol.
- **Campos:** `<mad-numeric-field>` e `<mad-money-field>` em app em inglês aceitam e mostram ponto decimal ("1,234.56"). `decimal-sep`/`thousand-sep` continuam valendo quando declarados.
- **Listagem (grid):** datas por extenso, dia da semana, mês/ano e a data padrão da coluna seguem o idioma do app, na tela e no Excel (em inglês "March 9, 2026" e mês/dia/ano). Excluir, "Sem registros" e os avisos da grade também.
- **Relatório:** total e subtotal dos grupos saem no idioma do app.
- **Workflow:** a linha do tempo do `<mad-wf-map>` (enviado, aprovado, devolvido, delegado…) e o status do fluxo saem no idioma do app.
- **App gerado:** Gantt (colunas padrão, meses e dias), assinatura, imagem, anexos, blocos, busca de itens e outros botões e avisos deixam de aparecer em português em app em inglês ou espanhol. Em português nada muda.

## [5.248.2] — 2026-10-30

### Correções

- **Linha de campos (`template` em %):** uma linha com colunas em porcentagem (`template="70% 30%"`) passava da margem direita: no modal do detalhe, o campo da direita encostava na borda. Agora as porcentagens contam a largura sem o espaço entre as colunas e a linha fecha certinho dentro da margem.

## [5.248.1] — 2026-10-30

### Correções

- **Detalhe (campo Calcular e condições):** num item de detalhe com um campo de mesmo nome do formulário principal (ex.: `valor` no lançamento e no item), o campo calculado (`compute="{qtde} * {valor}"`) e as condições (`*-when`) usavam o valor do formulário principal: 10 × 50 dava 10.000,00 em vez de 500,00. Agora usam o campo do próprio item, e um campo que só existe no principal continua valendo na fórmula.

## [5.248.0] — 2026-10-30

### Novidades

- **Login pela API:** o `access_token` do login (`POST /api/auth/login`) agora também abre o Copilot e Meus Dashboards (`/embed/v1/chat`, `/embed/v1/conversations` e os demais), para usar a IA do sistema num app próprio, como um app em Flutter. Antes essas rotas respondiam 401 "Token MCP invalido ou inativo.". O grupo da pessoa precisa da permissão de API `copilot` (ou `*`) e do programa Copilot IA; o token manual da tela Tokens de API continua fora.

## [5.247.1] — 2026-10-30

### Correções

- **Lista de detalhe:** com validação ao adicionar (`before-add`), a coluna que mostra dado de outra tabela (ex.: nome do produto) ficava vazia na linha recém-adicionada até salvar, e na edição que troca o produto continuava mostrando o antigo. Agora aparece na hora, já com o produto escolhido.

## [5.247.0] — 2026-10-30

### Novidades

- **Formulário com itens (detalhe):** o total no rodapé de uma coluna agora pode ser uma conta sobre os totais das outras colunas, com `total-formula` na `<mad-col>`. Ex.: na coluna de contribuição, `total-formula="{ctb} / {total} * 100"` mostra a contribuição do conjunto (137,24 de 779,50 = 17,61%), em vez de somar os percentuais das linhas. Cada `{campo}` vale a soma daquele campo em todos os itens, e o rodapé usa o mesmo formato da coluna. Serve para margem, preço médio ponderado e qualquer percentual sobre o total.

## [5.246.2] — 2026-10-30

### Correções

- **Combos e listas de seleção:** ao abrir a lista de um combo, escolher a opção e teclar Tab, o cursor ia para o próximo campo mas a lista continuava aberta por cima da tela, e era preciso usar o mouse para fechá-la. Agora Tab e Shift+Tab fecham a lista e levam ao campo seguinte ou anterior, mantendo a opção escolhida; a opção marcada com as setas do teclado também é aceita no Tab. Sair do campo por qualquer caminho fecha a lista. Vale para todos os combos: com e sem busca, de banco, com busca no servidor, de seleção múltipla e de marcar.
- **Combos e listas de seleção:** depois de escolher uma opção com o mouse ou com Enter, o Tab seguinte voltava ao topo da página em vez de ir ao próximo campo; e digitar com o cursor parado no combo trocava o valor por baixo sem a tela mostrar. Agora o Tab segue do combo, e digitar abre a lista já buscando o que foi digitado.
- **Seletor de ícone:** sair do seletor com Tab fecha o painel de ícones, e no Safari o cursor já abre na busca do painel.

## [5.246.1] — 2026-10-29

### Correções

- **Formulários:** o campo com `compute` só se atualizava quando o usuário saía de um campo decimal (`<mad-numeric-field>`), como a Quantidade. Agora acompanha a digitação nele também, como já acontecia no campo de moeda.

## [5.246.0] — 2026-10-29

### Novidades

- **Formulários:** `<mad-money-field>`, `<mad-numeric-field>` e `<mad-number-field>` aceitam `compute` para se preencherem com uma conta feita no navegador a partir de outros campos do formulário, sem ida ao servidor. Exemplo: `<mad-money-field name="total" compute="{preco} * {quantidade}" readonly />`. O valor é refeito a cada mudança, inclusive quando o código da tela preenche um campo com `$this->form->set()`, e vale a mesma fórmula da coluna calculada da Lista de itens: `round`, `max`, `min`, `abs`, `floor`, `ceil`, `if` e `discount`. Campo vazio conta como 0, e o resultado segue as casas decimais do campo.

### Atenção

- **Formulários:** o valor de um campo com `compute` vem da tela e é gravado como chegou. Quando ele não pode ser alterado por quem usa o sistema (preço, total de venda), refaça a conta no salvar.

## [5.245.0] — 2026-10-28

### Novidades

- **Gantt:** `<mad-gantt>` ganha `row-height` (altura da linha, 20–80 px) e `bar-height` (altura da barra, 10–60 px). Valor fora da faixa usa o padrão da densidade.

### Melhorias

- **Gantt:** linhas mais altas e barras mais grossas por padrão: linha de 45 px e barra de 25 px (`compact` 32/18, `spacious` 52/28). A barra tem a mesma altura em todos os zooms, sem afinar no Mês e no Ano.

### Correções

- **Gantt:** em barra curta, o percentual não fica mais por cima do nome da tarefa. Se não couber ao lado do nome, ele some, e o nome longo termina em "…".
- **Gantt:** esticar ou encurtar a barra pela ponta volta a funcionar na altura toda dela. A bolinha de ligar dependência ficava por cima da alça e o gesto virava uma ligação; agora a bolinha aparece um pouco fora da barra.

## [5.244.0] — 2026-10-28

### Melhorias

- **Listagem (grid):** `<mad-data-table>` agora tem o mesmo visual da `<mad-grid>` (cartão, cabeçalho, altura de linha, hover, quebras, total e vazio) em todo layout e no modo escuro, e segue o tema. Tabela HTML própria entra no padrão com `<table class="mad-dt">`.
- **Listagem (grid):** em `<mad-data-table>`, `compact` usa a densidade compacta da grade, `zebra` pinta com a cor de linha alternada do tema e `bordered` desenha a linha entre colunas.

## [5.241.2] — 2026-10-28

### Correções

- **Grade:** no tema ERP (e com `<mad-grid header-icons="hover">`), os botões de ordenar e filtrar que aparecem ao passar o mouse no título iam para o fim da coluna: numa coluna larga ficavam longe do título e colados no da coluna vizinha. Agora aparecem logo ao lado do título; na coluna alinhada à direita, logo antes dele. A largura das colunas não muda.

## [5.241.1] — 2026-10-28

### Correções

- **Grade:** numa grade com poucas linhas, o menu "Visões" era cortado no pé da grade, e os botões Salvar e Cancelar (e a opção "Compartilhar com todos") de "Salvar visão atual…" ficavam escondidos. Agora o menu abre por cima da página inteiro, como o de colunas.

## [5.241.0] — 2026-10-28

### Novidades

- **Grade:** visões salvas. Com `<mad-grid saved-views>`, a barra da grade ganha o menu "Visões": quem usa a tela guarda com um nome o jeito como a deixou (filtros da tela, inclusive período e listas, condições do filtro avançado, busca, ordenação, quantidade por página, colunas escondidas e Tabela/Cartões) e volta a ele com um clique. Cada visão pode ser renomeada, excluída ou marcada para abrir a tela já nela; "Visão padrão do sistema" volta tudo ao normal. Com `saved-views="shared"`, o administrador também compartilha visões com todos; `saved-views="everyone"` deixa qualquer usuário compartilhar. Filtro ou coluna que saiu da tela depois é ignorado ao aplicar a visão.

### Melhorias

- **Grade:** `<mad-grid reorder>` agora também funciona na grade agrupada por uma coluna (`group-by="uso"`): a linha se arrasta dentro do seu grupo e a ordem vale dentro dele. Agrupada por data com granularidade ou por campo de outra tabela, a alça continua escondida.
- **Tela inicial:** a "Atividade recente" e os "Atalhos rápidos" mostram o título da tela ("Tipos de obra") no lugar do nome técnico ("Infra Tipo Obra"). Tela sem título continua com o nome técnico separado em palavras.

## [5.240.0] — 2026-10-28

### Novidades

- **Grade:** dá para arrastar as linhas para mudar a ordem. `<mad-grid reorder="ordem">` mostra uma alça no começo de cada linha e grava a nova ordem na coluna `ordem`. Sem `order-by`, a grade já abre nessa ordem. Quando a grade está ordenada por outra coluna (clique no cabeçalho) ou agrupada, a alça some.
- **Formulário:** no código da tela, `$this->form->getList('campo')` devolve os valores de um campo de vários valores sempre como lista, venham eles separados por vírgula ou já em lista.

### Melhorias

- **Tela inicial:** o cartão Mensagens só aparece para quem tem acesso ao correio interno. Com o registro de acessos desligado (`MAD_REQUEST_LOG=0`), o quadro de atalhos vazio explica que os atalhos dependem desse registro.

### Correções

- **Combos:** o "+" ao lado do combo abria o cadastro sem os valores de `:create-params`: num combo que só lista construtoras, o Tipo do cadastro novo continuava em "Prestador de serviço", e o registro gravado não aparecia no combo. Agora o cadastro abre com esses valores já preenchidos.
- **Tela inicial:** a "Atividade recente" ficava vazia no Postgres e quando o registro de comandos SQL estava desligado. Agora ela mostra o que você criou, alterou ou excluiu nos últimos 7 dias, com o número de registros de cada gravação. O cartão Mensagens mostrava sempre 0; agora mostra as mensagens não lidas.

## [5.239.0] — 2026-10-27

### Novidades

- **Anexos:** dá para colar um print direto no campo de arquivos com Ctrl+V (ou Cmd+V): clique na área de arquivos e cole. O print entra na lista com o nome da data e da hora, pronto para enviar.
- **Lista de itens (`<mad-field-list>`):** cada coluna pode sumir em telas estreitas com `hide-below`, como nas colunas da grade: `<mad-field-list-column field="obs" label="Obs" hide-below="1100" />` esconde a coluna abaixo de 1100px, e as outras colunas fecham o espaço.
- **Substitutos do workflow:** o motivo do substituto pode ser uma lista fixa (Férias, Licença médica, Viagem…), com um comentário livre ao lado. A lista vem da variável `MAD_WF_DELEGATION_REASONS`, com os motivos separados por `|`. Sem a variável, o motivo continua sendo um texto livre.

### Correções

- **Lista de itens:** com muitas colunas, a lista empurrava o formulário inteiro para o lado e a coluna sem largura definida sumia. Agora só a lista rola de lado, dentro do espaço dela, e o "Adicionar linha" fica à vista. A coluna sem largura não fica mais estreita demais para ler.
- **Anexos:** depois de clicar em Enviar, o arquivo continuava na lista de envio, e um segundo Enviar mandava o mesmo arquivo de novo. Agora a lista esvazia depois do envio.
- **Anexos e comentários:** numa tela com lista de itens e anexos no mesmo formulário, o Enviar do anexo falhava com "Não foi possível concluir a operação". Agora o anexo é gravado normalmente.
- **Combos e busca:** o botão "+" ao lado do combo, o "Cadastrar novo" de quando a busca não acha nada e o "Novo" da busca apareciam para quem não tem acesso à tela de cadastro e levavam a "Permissão negada". Agora esses botões só aparecem para quem pode cadastrar.

## [5.238.0] — 2026-10-27

### Correções

- **Painel:** o cartão de número (`<mad-db-metric-card>`) e o gráfico (`<mad-db-chart>`) montados só com `model=` ignoravam o período e a barra de filtros do painel: o "Custo no período" somava a tabela inteira. Agora eles seguem o período e os filtros, como os que já recebiam a consulta do painel.
- **Calendário:** um evento de vários dias com início e fim só com data aparecia um dia mais curto: a atividade de 03/11 a 07/11 ocupava de 03 a 06. Agora ela ocupa até o dia 07, e arrastar ou esticar o evento grava o último dia certo. Evento de um dia só continua com um dia.
- **Quadro (kanban):** uma busca do quadro que contava registros ligados (como "quantos participantes") derrubava o quadro inteiro no Postgres, com uma mensagem de erro no lugar dos cartões. Agora os cartões, a contagem e o total de cada coluna aparecem normalmente.
- **Busca com vários valores:** depois de escolher um item, o texto digitado ficava na caixa e a próxima busca emendava no anterior ("Urgente" + "Teste" virava "UrgenteTeste", e o botão Adicionar criava o item com o nome emendado). Agora a caixa esvazia a cada escolha, e os resultados da última busca continuam na lista para escolher mais de um.
- **Formulário:** a dica embaixo de um campo sumia de vez quando o formulário era salvo com erro em outro campo. Agora ela continua lá, e a mensagem de erro do campo aparece no lugar dela só enquanto o erro existir.

### Atenção

- **Painel:** um cartão ou gráfico com `model=` que precisa continuar mostrando o total geral, sem o período e os filtros, passa a usar `:query="\App\Models\SeuModelo::query()"`.

## [5.237.0] — 2026-10-27

### Novidades

- **Campos:** no `<mad-daterange-field>` dá para digitar as datas de início e fim no próprio quadro do período, com a máscara do campo (dd/mm/aaaa). Enter ou **Aplicar** confere as datas, o fim igual ou depois do início e os limites do campo. Calendário e atalhos continuam.

### Correções

- **Listagem (grid):** coluna com selo (`badge`) e valor vazio mostrava uma bolinha sem texto. Agora a célula fica vazia, a não ser que o mapa do selo tenha um rótulo para o vazio.
- **Tema:** o selo `primary` aparecia cinza, quase igual ao `secondary`, e um status como "Em execução" parecia parado. Agora usa a cor principal do tema.

## [5.236.0] — 2026-10-27

### Novidades

- **Campos:** `hint-icon` nos campos de texto, seleção, combo, data, data e hora, área de texto, moeda e número leva a ajuda (`hint`) para um ⓘ ao lado do rótulo, que abre ao passar o mouse, focar ou tocar no celular. Com texto (`hint-icon="..."`), o ⓘ mostra esse texto e o `hint` continua embaixo.
- **Campos:** `<mad-display-field html>` mostra texto formatado (negrito, listas, links) gravado pelo editor de texto, com a mesma limpeza do editor. Sem `html`, o texto continua aparecendo como foi digitado.
- **Combo:** cor por opção. No `<mad-select-field>`, `colors="aberto:info|concluido:success"` (ou a cor no item, `['aberto' => ['Aberto', 'info']]`); no `<mad-dbcombo-field>`, `color-column="cor"` lê a cor de uma coluna da tabela. Um ponto colorido aparece antes de cada opção e do valor escolhido. Vale tom (`info`, `success`, `warning`, `danger`, `primary`), nome em português (`azul`, `verde`) ou código (`#16a34a`).
- **Upload:** PDF e imagem do upload agora abrem dentro de um `<iframe>` na própria tela (prévia do arquivo). Antes a moldura ficava em branco.

### Melhorias

- **Detalhe:** o histórico de alterações (`<mad-change-timeline>`) usa a fonte do texto da página no nome da tabela, no registro, no campo e na hora, que antes apareciam numa fonte de máquina de escrever.

### Correções

- **Autenticação:** quem abria o endereço de uma tela sem estar logado ia ao login e, depois de entrar, caía no Início. Agora volta para a tela pedida, com os mesmos parâmetros. E quem já está logado e abre um link de login com destino vai direto para a tela.

## [5.235.0] — 2026-10-27

### Melhorias

- **Listagens e relatórios:** a tela com `require-filter` que já abre com um filtro preenchido (o período padrão da tela ou o período que veio no link) mostra os registros direto, sem pedir que você clique em Buscar. O **Limpar** volta ao período padrão já carregado. Sem filtro nenhum, a tela continua abrindo vazia e pedindo os filtros.

### Correções

- **Menu lateral:** num grupo que abre uma tela ao ser clicado, fechar o grupo também levava para a tela dele. Agora fechar só recolhe o grupo, e abrir continua levando à tela.

## [5.234.0] — 2026-10-27

### Novidades

- **Gantt:** com `show-bar-avatars`, o responsável aparece num círculo com as iniciais dentro da barra, no começo dela, e acompanha a barra quando ela é arrastada. Sem o atributo, o avatar continua só na coluna.
- **Gantt:** arrastar o fundo do gráfico com o mouse rola a linha do tempo, como uma mãozinha. Barras, alças e cliques continuam como antes.
- **Topo do app:** o logo leva para a tela inicial de quem está logado.
- **Trilha do topo:** o módulo, o grupo e a tela de origem viraram links. O módulo abre a primeira tela dele, e a tela de origem volta para a lista de onde a ficha saiu.
- **Login (variante 6):** a imagem de fundo do tema aparece no painel da marca, sob um véu na cor da marca, com o título e os destaques legíveis.

### Melhorias

- **Perfil no topo:** quem não tem foto vê as iniciais do nome no círculo, como no Google, em vez da silhueta cinza.
- **Menu lateral:** com o painel recolhido, o módulo aberto por cima ganhou o botão **Fixar**, que deixa o menu aberto ao escolher a tela. A escolha fica guardada.

## [5.233.0] — 2026-10-27

### Novidades

- **Seletor de ícone:** o `<mad-icon-field>` ganhou a aba Tabler ao lado da Lucide. Quem usa a tela escolhe entre os mais de 6 mil ícones do Tabler com a mesma busca, o mesmo teclado e os mesmos recentes, e o campo grava `tabler:<nome>` (ou `tabler:<nome>-filled`, na versão preenchida). Um valor Tabler já salvo aparece desenhado no campo e abre direto na aba Tabler. A lista do Tabler só é baixada quando alguém abre a aba.

### Correções

- **Seletor de ícone:** depois de trocar o ícone, o campo continuava mostrando o desenho anterior; e a grade às vezes ficava sem desenho depois de uma busca. Agora o campo mostra o ícone escolhido e a grade desenha a cada busca.

## [5.232.1] — 2026-10-27

### Correções

- **Organograma:** a árvore abria em 100% encostada à esquerda, e numa estrutura larga (uma EAP com três entregas, por exemplo) o que passava da largura ficava fora da vista, sem sinal de que existia. Agora o `<mad-org-chart>` abre ajustado: a árvore que cabe fica centralizada, e a que não cabe é reduzida até caber (no mínimo 50%, para o texto continuar legível). Dentro de uma aba ou cortina ainda fechada, o ajuste espera a área aparecer. O botão **Resetar** virou **Ajustar** e refaz esse ajuste.

## [5.232.0] — 2026-10-27

### Novidades

- **Dias úteis:** prazos e cronogramas podem contar por um calendário próprio, com os dias da semana e os feriados dele, em vez dos da filial. Serve para um CD que trabalha aos sábados ou para o recesso de fim de ano de uma equipe.

### Melhorias

- **Formulários:** campo com erro ao salvar fica bem mais visível: o rótulo fica vermelho, a mensagem ganha um marcador e a tela rola até o primeiro campo com erro, que pisca. O aviso diz quais campos corrigir ("Corrija Responsável e Prazo da resposta.") e a lista do combo não abre mais por cima da mensagem de erro.
- **Listagens:** excluir um registro que tem partes que saem junto com ele (as etapas de uma obra, os itens de um contrato) agora pede uma segunda confirmação dizendo o que vai junto ("Junto com este registro também serão excluídos: Etapas (2 registros)") com o botão **Excluir tudo**.
- **Listagens:** o aviso de "registro em uso" não cita mais as partes que sairiam junto com o registro: diz só quem de fato o segura — inclusive o que usa essas partes ("em uso em Atividades (2 registros)").

### Correções

- **Filtros:** a lista com caixas de marcar (`<mad-dbselect-check-field>` e `<mad-select-check-field>`) sumia de dentro do bloco de filtros da listagem, do painel, do kanban, do calendário e do Gantt. Agora aparece e filtra por todos os valores marcados.
- **Filtros:** filtro de várias opções (`multiple`, `<mad-select-check-field>`, `<mad-dbselect-check-field>`) reabria sem nada marcado depois de Aplicar, e o Aplicar seguinte limpava o filtro. Agora o bloco reabre com as opções escolhidas.
- **Formulários:** a lista de opções marcadas (`<mad-checkbox-group-field>` e os outros campos de várias opções gravados numa coluna) era recusada ao salvar com "não pode ter mais que 20 caracteres" mesmo cabendo na coluna. Agora a conferência olha o que vai ser gravado, e não marcar nada cai no obrigatório.
- **Passos:** a situação escrita no próprio passo (`<mad-step status="completed">`, `active`, `pending`) era ignorada e a trilha seguia só o `current`. Agora a situação do passo vale; passo sem ela segue o `current`.

## [5.231.0] — 2026-10-27

### Novidades

- **Ícones Tabler:** além do Lucide, as telas agora desenham os mais de 6 mil ícones do Tabler Icons. Escreva o nome com o prefixo `tabler:` em qualquer lugar que aceita ícone (ações da listagem, botões, menu, cabeçalho da página…): `icon="tabler:truck"`, e `icon="tabler:heart-filled"` para a versão preenchida. Ícone sem prefixo continua Lucide, então nada muda nas telas que você já tem. O ícone sai com o mesmo tamanho e cor dos ícones Lucide ao lado, e a página só baixa o desenho dos ícones que usa. Nomes em tabler.io/icons.

## [5.228.3] — 2026-10-27

### Correções

- **Indicadores do painel:** o ícone de ajuda (ⓘ) do `<mad-kpi-card help="...">` aparecia fino e desalinhado, sobretudo no Windows, diferente dos outros ícones do cartão. Agora ele tem o mesmo traço e tamanho dos ícones ao lado do rótulo e escurece ao passar o mouse.

## [5.228.2] — 2026-10-26

### Correções

- **Listagem, relatório e exportação:** tela montada sobre um model sem chave primária (`$primaryKey = null`, comum em tabela de carga) abria com erro de SQL. Agora a listagem, o relatório e a exportação para Excel e CSV abrem e trazem cada linha uma vez.

## [5.228.1] — 2026-10-26

### Correções

- **Empresas (banco por empresa):** a empresa com o campo Conexão preenchido à mão aparecia como "Provisionado" sem ter banco, o login entrava e toda página dava erro, sem conseguir nem sair. Agora ela fica "Não provisionado", com o Provisionar banco à vista, e o login recusa (ou oferece "Criar o banco e entrar" para quem pode provisionar).
- **Empresas (banco por empresa):** o Provisionar banco passa a usar o nome digitado em Conexão e cria o banco com esse nome. Quando o nome não pode ser usado (fora das conexões permitidas, conexão do próprio sistema ou já usada por outra empresa), o motivo aparece antes de confirmar, com as conexões permitidas.
- **Login:** sessão aberta numa empresa cujo banco deixou de responder volta para a tela de login com o aviso do motivo, em vez de erro em todas as páginas.

## [5.228.0] — 2026-10-26

### Correções

- **Chat IA:** com o banco do sistema num PostgreSQL próprio e o framework em SQLite (o padrão do servidor próprio), confirmar uma alteração pedida ao chat dava sempre "Confirmação expirada ou inválida" e nada era gravado; o histórico das conversas, os favoritos e os painéis de "Meus Dashboards" também não ficavam salvos. Agora a alteração confirmada é feita, e conversas, favoritos e painéis ficam guardados na conexão `ai` do framework, sem criar tabelas no banco do sistema. O que já estava salvo no banco do sistema continua aparecendo.
- **Chat IA:** quando o chat não consegue guardar ou ler o pedido de confirmação, a mensagem diz isso, em vez de "expirada", e o cartão de confirmação mostra se a alteração foi feita ou por que não foi.

## [5.227.0] — 2026-10-25

### Melhorias

- **Driver REST:** o Database Manager do MadBuilder passa a ver e editar as tabelas de todos os schemas do PostgreSQL do sistema, como `bi.grupo`, e não só as do schema padrão, com a chave primária visível também para usuário do banco só com leitura. Tabelas de sistema continuam fora.

### Correções

- **Multiempresa:** no Provisionar banco, a tabela compartilhada que está em outro schema do PostgreSQL, como `bi.grupo`, é copiada para o banco da empresa; a de mesmo nome no schema padrão continua separada por empresa.
- **Listagem:** em tabela de outro schema do PostgreSQL, como `bi.item`, a coluna de um campo de outra tabela (`{grupo->nome}`) num Model sem a relação declarada mostrava, buscava e filtrava pela tabela de mesmo nome do schema padrão, com outros registros. Agora usa a tabela certa, `bi.grupo` ou a que a chave estrangeira aponta; quando não dá para saber qual é, a célula fica vazia e o campo fica fora da busca e do filtro, em vez de mostrar dado de outra tabela. Na busca, `:search-columns` passa a aceitar o schema na frente (`bi.grupo.nome`).

## [5.226.0] — 2026-10-25

### Novidades

- **Unidades:** o cadastro de Unidades ganhou "Logo (modo claro)" e "Logo (modo escuro)" na seção Aparência. O logo enviado aparece no topo do sistema para quem está na unidade e no login, no lugar do logo do tema, sem precisar criar um tema para cada cliente. Só o logo claro vale nos dois modos; unidade sem logo continua com o do tema.
- **Páginas:** `<mad-page-container frameless>` abre a tela sem o topo e sem o menu do sistema, ocupando a janela inteira: bom para painel de cozinha, chamada de senha ou TV. Um botão "Menu" no canto mostra o menu de novo sem sair da tela; ao trocar de tela, o sistema volta ao normal.

### Melhorias

- **Site:** o perfil que o cliente novo recebe ao se cadastrar pelo site pode ser indicado pelo código do perfil, que é o mesmo em todo ambiente. Antes valia só o número do perfil, que muda de um ambiente para outro, e o cliente podia entrar com o perfil errado.
- **Chat IA:** o cartão da consulta mostrava o nome técnico da ferramenta ("List cad setor"). Agora mostra o que está acontecendo, como "Consultando setores · 3 registros" e "Cadastrando setor", também na confirmação de escrita e no histórico da conversa. Vale depois de publicar a configuração do MCP de novo.

### Correções

- **Data de criação e de alteração:** no código da tela, `$registro->created_at` e `updated_at` chegavam como texto, e `->format('H:i')` ou `->diffForHumans()` não funcionavam. Agora são datas. Listas, formulários e a API continuam mostrando o mesmo valor de antes.
- **Site:** numa página com mais de uma parte variável no endereço, como `loja/{slug}/pedido/{codigo}`, as partes além do `{slug}` aceitavam espaço e ponto e a página abria sem achar o registro. Agora todas seguem o formato do `{slug}` (letras, números, hífen e sublinhado) e chegam à página pelo próprio nome.
- **Teste Online:** com várias pessoas salvando o mesmo projeto, uma publicação emendava na outra e o clique no app desistia com "Sistema em atualização — a ação não foi concluída". Agora a ação espera a publicação terminar (até 3 minutos, com a faixa "Atualizando o sistema" na tela) e segue sozinha.

## [5.225.0] — 2026-10-25

### Melhorias

- **Gantt:** cronograma grande abre e rola rápido. Acima de 300 linhas, a lista e o gráfico desenham só o que está na tela e trocam as linhas ao rolar. Com 1.500 tarefas, a tela abre com 2 mil elementos no lugar de 28 mil. Para desenhar tudo de uma vez, use `virtual-rows="false"`; para mudar o limite, `virtual-rows="500"`.

### Correções

- **Site:** dava para criar uma página do site no endereço `/wf`, que é o do link de decisão da pessoa externa no workflow. Agora o editor recusa esse endereço, como já fazia com `/app` e `/api`.
- **Fluxo de aprovação:** em sistema com banco separado por empresa, o link enviado à pessoa externa abria "Link inválido". Agora o link leva a empresa e abre o pedido no banco dela. Quem está logado no sistema em outra empresa também consegue abrir o link.

## [5.224.0] — 2026-10-25

### Correções

- **Banco de dados:** model com tabela em outro schema do PostgreSQL (`bi.grupo`) funciona na multisseleção gravada em outra tabela (`mode="table"` sem `foreign-key`), no MCP do app e nas consultas do Copilot IA. Antes a multisseleção não gravava as marcas e abria vazia na edição, e o Copilot recusava a tabela.
- **Copilot IA:** a consulta pode citar a tabela com o schema (`bi.grupo`) ou só pelo nome (o do schema padrão). Nome que existe em mais de um schema, sem o do padrão, pede o nome com o schema. As permissões do perfil valem igual nos dois jeitos.
- **Validação:** `unique` e `exists` sobre tabela de outro schema não aplicam mais o filtro de unidade da tabela de mesmo nome do schema padrão.
- **Assistente de IA:** consultas do assistente passam a respeitar sempre o acesso por perfil e por unidade, mesmo escritas de formas incomuns. Comentário no fim da consulta (`-- …`) não quebra mais a execução.

## [5.223.0] — 2026-10-25

### Novidades

- **Preferências › Segurança:** o bloqueio por senha errada ficou ajustável: tentativas por usuário, tentativas por endereço e o tempo de bloqueio. Em branco continuam 5, 20 e 15 minutos.
- **Preferências › Segurança:** a política de senha ficou ajustável: tamanho mínimo (de 8 a 128), quais tipos de caractere a Senha forte exige e "Recusar senhas fáceis", que barra senhas muito usadas, como `12345678` e `Senha@123`, e senhas com o nome, o login ou o e-mail da pessoa. Quem não mexer segue com a regra de antes.
- **Copilot IA e Meus Dashboards:** viraram permissões da tela de Grupos. O grupo Administrador já vem com os dois; os outros grupos usam depois que você liberar.
- **Planos e licenças:** novo campo "Limite de unidades". Em branco continua valendo uma unidade só, como antes; com 2 ou mais, o cliente abre as próprias filiais até esse número. Na licença, o limite vale por cima do plano.
- **Unidades da empresa:** o administrador da unidade do cliente ganha a tela Unidades da empresa quando o contrato libera mais de uma unidade. Ele vê só as unidades da empresa dele, cria a filial nova, troca o nome e desativa a que não usa mais. A filial nova usa o plano, os módulos e a validade do contrato da empresa, e aparece na troca de unidade só para quem foi vinculado a ela.
- **Site · Cadastro:** `<mad-site-signup-form phone="optional">` (ou `phone="required"`) pede o celular no cadastro, com `phone-label` para o rótulo, como "WhatsApp da clínica", e máscara de celular no português do Brasil. O número chega ao aviso de conta criada junto com os outros dados.
- **Perfis da empresa:** o administrador da unidade do cliente ganha a tela Perfis da empresa. Ele parte de um perfil-modelo (os perfis que você marcou como atribuíveis pelo administrador da unidade) com "Criar a partir deste", ajusta os grupos e as telas e salva um perfil só da empresa dele. O perfil aparece no cadastro de usuários dele e vale só nas unidades daquele contrato. Os modelos continuam só com você.
- **Anexos:** uma tabela de anexos pode servir várias telas. Em `<mad-attachments>`, `:filters` mostra só os anexos daquela tela e `:defaults` preenche o anexo novo, como no `<mad-whiteboard>`. Exemplo: `:filters="[['entidade', '=', 'projeto']]"`. O filtro de igualdade já vale de padrão, e quem envia não consegue trocar esses valores.
- **Anexos:** campos por anexo. Coloque campos dentro do `<mad-attachments>` (tipo do documento, validade) e eles aparecem no envio e são gravados em cada arquivo. A lista mostra o que foi preenchido, como "Tipo: Contrato · Validade: 31/12/2026".
- **Logs:** o log de requisições ganhou prazo. Em Logs › Requisições, escolha guardar 30, 90, 180 ou 365 dias, ou tudo. Todo dia às 03:15 sai o que passou do prazo, sem pesar no app. No servidor, o prazo padrão vem de `MAD_REQUEST_LOG_DAYS` no `.env`. Sem prazo, o log guarda tudo, como antes.
- **Fluxos de aprovação:** um passo pode pedir a ciência de todas as pessoas de uma lista ligada ao registro, como os participantes de um projeto ou os presentes de uma reunião. Cada pessoa recebe a própria pendência, quem aparece duas vezes recebe uma só, e dá para filtrar a lista (por exemplo, só os responsáveis). "Todos", "qualquer um" e "quórum" valem sobre a lista.
- **Fluxos de aprovação:** pessoa de fora do sistema (consultoria, empreiteiro) pode dar ciência ou aprovar sem login. Ela recebe por e-mail um link pessoal, que vale uma vez e expira no prazo do passo (ou em 30 dias), vê o resumo do pedido e decide. A decisão fica na trilha com o e-mail dela, o IP e o navegador. O link pode ser reenviado e, se o passo for escalado para um usuário, deixa de valer.
- **Gantt:** cronograma grande abre rápido com `initial-limit`: `<mad-gantt initial-limit="200">` mostra as 200 primeiras tarefas e, no rodapé, "Mostrando 200 de 1.500 tarefas" com o botão "Mostrar todas". A busca continua procurando em todas, e o caminho crítico, as dependências e os números do rodapé contam todas. Sem o atributo, nada muda.

### Melhorias

- **Senha:** a lista de requisitos que aparece ao digitar a senha nova mostra só o que o sistema cobra, e o aviso de senha recusada sai no idioma do app.
- **Perfis:** a sua lista de Perfis mostra só os perfis da plataforma. Os perfis que cada cliente cria ficam com ele.
- **Comentários:** `<mad-comments>` também aceita `:defaults`, para uma tabela de comentários de várias telas.

### Atenção

- **Copilot IA e Meus Dashboards:** quem não é do grupo Administrador deixa de ver o Copilot e Meus Dashboards até você liberar em Grupos.
- **Unidades da empresa:** quando o cliente abre a primeira filial, o contrato dele passa a ser da empresa, e é assim que as filiais herdam o plano. A mesma pessoa em duas filiais conta como um usuário só. Conta que divide a empresa com outros clientes não abre filial sozinha: a tela avisa para falar com o atendimento.
- **Perfis da empresa:** o perfil do cliente nunca passa do que os perfis-modelo têm nem do que o plano dele inclui. Um grupo que você tirar de todos os modelos sai também dos perfis criados a partir deles. Perfil em uso não se exclui: a tela diz quantas pessoas ainda o usam.
- **Fluxos de aprovação:** o link da pessoa externa abre a única página do sistema sem login além do site. Ela mostra só os campos que o passo deixa ver.

## [5.222.14] — 2026-10-25

### Correções

- **Usuários:** quem cadastra usuários sem ser administrador via, no campo "Página Inicial", todas as telas do sistema, inclusive as de administração (PHP Info, Grupos, Perfis, logs). Agora a lista mostra só as telas dos perfis que essa pessoa pode dar, mais a que o cadastro já tem, e outra escolha é recusada ao salvar.
- **Usuários:** no cadastro de quem tem acesso que só o administrador dá, "Página Inicial" e "Idioma" continuavam editáveis, e uma troca de senha enviada por fora da tela era ignorada com "Usuário salvo". Agora os dois campos ficam só leitura, e a mudança, inclusive de senha, é recusada com o aviso de que só um administrador pode alterar a conta.

## [5.222.13] — 2026-10-25

### Novidades

- **Lista de itens:** `allow-negative` na coluna de número ou dinheiro aceita valor negativo, como no campo de dinheiro. Sem ele, digitar "-" mostra um aviso, em vez de gravar o número sem o sinal calado.
- **Lista de itens:** `disabled` na própria lista (ou travar o campo da lista pelo código da tela) deixa a lista inteira só leitura: some adicionar, remover e ordenar, e todas as colunas ficam travadas.
- **Calendário:** `tooltip-field` na `<mad-calendar>` (campo ou modelo como `{paciente->nome} · {observacao}`) mostra a dica ao passar o mouse no evento. O bloco estreito da Semana corta o texto, e a dica mostra o texto inteiro.

### Correções

- **Empresas (dados separados por empresa):** um registro não é mais gravado em outra empresa quando o `tenant_id` chega preenchido com uma empresa diferente da ativa. O formulário mostra o erro no campo, e a API responde 422.
- **Cadastro pelo site:** com os dados separados por empresa, cada conta criada pelo site nasce numa empresa própria. Antes, a unidade nascia sem empresa e o cliente novo via os registros de todas as empresas.
- **Cadastro pelo site:** se o código do app que roda depois do cadastro falha (criar a licença, os cadastros iniciais), a conta é desfeita e o formulário volta com a mensagem de erro. Antes sobrava um login sem empresa ou sem licença, sem aviso nenhum.
- **Empresas:** um usuário logado numa unidade sem empresa vê só os registros sem empresa, e não mais os de todas.
- **Telas de detalhe:** a propriedade de id do registro aberto (`public int $notaId`) não pode mais ser trocada pelo navegador para agir sobre um registro de outra empresa.
- **Lista de itens dentro de um Detail Form:** a coluna de arquivo não aceita mais o caminho de um arquivo que não é do item, e fica vazia.
- **Download de arquivo:** quando a tela informa o registro dono do arquivo, o link de download confere que quem baixa enxerga esse registro e que o arquivo ainda é dele.
- **Imagem, avatar e assinatura na própria coluna:** só uma imagem de verdade (PNG, JPEG, WebP ou GIF) é gravada. Conteúdo que não é imagem fica de fora e o campo mantém a imagem que já tinha. O SVG só é gravado com a opção ligada.
- **Log de requisições:** a chave das telas públicas (`?chave=`, `?key=`) e as assinaturas na URL não aparecem mais inteiras no log, nem no Referer da tela seguinte.
- **Acesso MCP:** os tokens que o Copilot e a Central de Comando criam a cada login agora vencem junto com a sessão. A lista "Meus tokens ativos" não cresce mais a cada entrada.
- **Acesso MCP:** com o MCP desligado, a aba Acesso MCP não aparece e não dá para gerar token que aponta para um endereço que não existe.
- **Mensagens de erro:** o diálogo e o aviso que a tela monta com a mensagem do banco mostram uma frase simples, sem o comando SQL nem o caminho do arquivo do banco.
- **Modo Dedicado:** o Copilot e Meus Dashboards leem o banco da empresa de quem está logado. Empresa sem banco preparado é recusada.
- **Estouro de memória:** quando uma tela tenta carregar dados demais, a causa fica registrada no log do servidor, e a tela mostra "A tela tentou carregar dados demais de uma vez" no lugar do erro genérico.
- **Auditoria:** as datas de criação e alteração seguem o relógio de teste do app.
- **Método estático pela URL (`?static=1`):** só vira endereço o método `public static` que recebe o pedido. Os auxiliares que o gerador cria no Gantt e no Calendário, os métodos protegidos e os de outra assinatura respondem 404 sem executar. Um pedido que não serve ao método responde 400, e não mais erro 500 com o arquivo e a linha.
- **Método estático pela URL:** o tipo de conteúdo, o código e o redirecionamento que o método define agora chegam ao navegador. Dá para servir CSS, texto ou CSV e redirecionar para o WhatsApp. O método também pode devolver a resposta pronta ou uma lista, que vira JSON.
- **Método estático pela URL:** sem permissão na tela, a resposta é JSON com o motivo, e não mais a página HTML de acesso negado.
- **Senha:** a senha agora tem no mínimo 8 caracteres mesmo com a política forte desligada, também quando o administrador define a senha de alguém no cadastro de usuários.
- **Login por e-mail:** com o login pelo e-mail ligado, o convite e o link de definir senha mostram o e-mail com que a pessoa entra, e o campo Login do cadastro avisa que a pessoa entra pelo e-mail.
- **Convite e redefinição de senha:** depois de definir a senha, a pessoa vai direto para a tela de login com o aviso "Sua senha foi definida" e o login dela já preenchido. Antes caía num formulário de "Redefinir senha" e parecia que nada tinha sido gravado.
- **Meu perfil:** a tela de conta (`/app/conta/configuracoes`) e o assistente da verificação em duas etapas seguem o idioma do app. Sem nenhum método ligado, a tela diz onde o administrador liga. As abas "em breve" que não faziam nada saíram.
- **Sessão única e troca de senha:** com "uma sessão por usuário" ligada, entrar de novo derruba a sessão do outro navegador. Trocar a senha em Meu perfil derruba as outras sessões abertas da conta, e redefinir pelo link derruba todas.
- **Menu lateral:** o item "Logout" aparece traduzido ("Sair" em português, "Salir" em espanhol).
- **Tela sem acesso:** quem abre uma tela sem permissão vê "Sem acesso" no topo, e não mais "Logout".
- **Log de alterações:** o título e as operações (criado, alterado, excluído) aparecem no idioma do app.
- **Grupos:** a lista de programas mostra só o nome da tela, sem o nome técnico da classe, e a busca casa só pelo nome da tela.
- **Grupos:** marcar uma ação de uma tela que ainda não estava no grupo agora inclui a tela junto. Antes a marcação sumia calada ao salvar.
- **Unidades e usuários pelo "+" do combo:** a unidade ou o usuário criado pelo botão "+" de um combo volta selecionado nele.
- **Formulários do site:** o envio recusado (termos sem marcar, envio rápido demais, senha curta, e-mail em uso) volta para a página com a mensagem do erro. Antes o formulário voltava preenchido e sem dizer por quê.
- **Assinatura:** o contrato gerenciado pelo administrador do sistema mostra o plano, a validade, os módulos e os usuários usados da licença, em vez de "Sem plano R$ 0,00". A tela abre só para leitura também com a cobrança desligada, desde que o licenciamento esteja ligado.
- **Assinatura:** Editar uma assinatura gravada abre o quadro com ela desenhada, para ajustar sem refazer. Limpar começa de novo.
- **Planos:** preço mensal e anual, dias de teste, vitrine e destaque aparecem e são gravados também com a cobrança desligada, porque a vitrine do site usa esses dados. Só os extras do plano continuam dependendo da cobrança.
- **Planos:** com a cobrança desligada, o plano novo já abre com "Aparece na vitrine" desligado, igual ao que o Salvar grava.
- **Vitrine de planos do site:** o selo "Economize até X% no plano anual" aparece alinhado aos botões Mensal e Anual, com fundo próprio, e no celular quebra para a linha de baixo sem estourar a largura.
- **Listagem com fonte própria:** editar uma célula, abrir, editar ou excluir uma linha de listagem montada sobre uma consulta própria volta a funcionar. Sem model ligado, a edição na célula avisa que não gravou, em vez de sumir sem aviso.
- **Listagem:** a ordenação padrão escrita como `CASE WHEN ...` deixou de ser descartada e a lista abre na ordem pedida.
- **Listagem:** a função de transformar valor recebe as relações da linha como objeto, então `$row->cliente->nome` funciona como no resto da tela.
- **Listagem:** nova prop `empty-text` (também `no-results-message`) para trocar o "Nenhum registro encontrado" da lista vazia.
- **Listagem no celular:** os campos de `card-columns` são achados escritos com ou sem chaves (`{nome}` ou `nome`). Se nenhum casar, o cartão mostra todas as colunas em vez de ficar vazio.
- **Listagem atrás da cortina:** ao salvar num formulário aberto em cortina lateral ou janela, a listagem que ficou atrás é relida e mostra o registro novo ou alterado.
- **Filtros:** o chip do filtro de seleção mostra o rótulo também quando as opções vêm de constante, prop ou método da tela (`:items="Pedido::SITUACOES"`), e não mais o valor cru.
- **Busca da listagem:** a busca geral de `<mad-grid self searchable>` sem `:search-columns` volta a filtrar, procurando nas colunas declaradas.
- **Checklist:** `:items` em mapa id => rótulo, como no campo de seleção, mostra as linhas. Antes a lista vinha vazia e o contador dizia "0 de 2 selecionados".
- **Cadastro rápido do combo:** o termo digitado vai para o campo da coluna exibida no combo (o nome), não mais para o primeiro campo do cadastro.
- **Editor de texto rico:** o texto posto pela tela numa ação (botão "Montar texto", por exemplo) aparece no editor, e o envio grava o texto novo.
- **Campos de número e dinheiro:** o mínimo e o máximo do campo valem também ao salvar. Antes eram só um atributo da página, e "% de repasse" com máximo 100 gravava 150.
- **Campos de data:** o valor que chega ao método de mudança do campo, e à propriedade da tela com o mesmo nome do campo, vem sempre no formato do banco (aaaa-mm-dd). Antes podia vir dd/mm/aaaa e ser lido com dia e mês trocados.
- **Modo leitura do formulário:** o campo de busca de registro também vira rótulo e valor, e `:readonly` nele trava a busca de verdade.
- **CNPJ, CEP e campos com máscara:** sem `strip-mask` escrito, a máscara sai ao salvar quando não cabe no tamanho da coluna. Uma clínica nova não conseguia salvar os dados da clínica por causa do limite de 14 caracteres do CNPJ.
- **Lista de itens:** preencher as linhas na abertura da tela já mostra as linhas. Antes a lista abria vazia.
- **Lista de itens:** `disabled` ou `readonly` escrito na própria tag `<mad-field-list>` também trava a lista inteira (sem adicionar, remover ou editar linha).
- **Pastas e tags de Documentos:** depois de criar uma pasta ou uma tag, o quadro de criação volta vazio. O nome digitado num não vai mais parar no outro.
- **Tela aberta por um tempo:** com a sessão de segurança vencida (aba esquecida aberta), o primeiro clique recarrega a página uma vez e o próximo funciona. Antes todo botão falhava em silêncio até um recarregamento manual.
- **Pré-visualização do Studio:** entrar pelo botão de pré-visualização abre o app direto, sem o desvio de endereço que derrubava o login.
- **Botão que navega:** `:params` escrito como objeto (`{id: item.id}`) chega à tela de destino. E a tela que recebe o registro por um nome diferente de `id` (`show($paciente_id)`, por exemplo) recebe o valor.
- **Atualização parcial da tela:** propriedade usada num `@if`, `@foreach` ou `@isset` do Blade que muda numa ação redesenha a tela. Antes o bloco condicional ficava como estava até recarregar.
- **Ícones:** redesenhar um ícone (abrir cortina, trocar de aba, carregar lista) não refaz mais todos os ícones da página. Telas grandes ficam leves em toda interação.
- **Ícones:** `icon="whatsapp"` desenha o ícone do WhatsApp. Antes não aparecia nada.
- **Cortina ou janela aberta pelo endereço:** ao trocar de tela pelo menu, pela navegação ou pelas abas, a cortina aberta pelo link (`/app/grupos/novo`) fecha, em vez de ficar por cima da tela seguinte.
- **Abas:** um link direto para uma tela abre essa tela, mesmo com abas salvas no navegador. Antes abria a última aba salva. Entrar pela raiz do app continua trazendo a aba salva.
- **Abas:** abrir uma tela pelo link enquanto uma aba salva ainda carregava podia levar o menu lateral e o caminho do topo para a aba de trás. Agora eles ficam com a tela que está na frente.
- **Menu:** voltar pelo navegador para uma tela fora do menu não deixa marcado o item da tela de onde se veio, igual à abertura direta do endereço.
- **Trilha do topo:** tela fora do menu, de um módulo que não aparece no menu lateral, mostra o próprio módulo na trilha. Antes mostrava o módulo que estivesse aberto, diferente para cada perfil.
- **Atualização do app:** todos os arquivos de estilo e script do casco levam a versão do framework. Depois de atualizar, o navegador não fica mais com a cópia antiga de fontes, tema, gráficos, editor de texto e alertas.
- **Calendário:** `popover-title` e `popover-content` aparecem ao passar o mouse no evento. Antes eram aceitos e não faziam nada. Sem dica nenhuma, passar o mouse mostra o título inteiro do evento.
- **Calendário:** evento com início só de data (sem hora) aparece na faixa de dia inteiro das visões Semana e Dia. Antes aparecia só no Mês.
- **Calendário com `end-field`:** evento com a data de fim vazia aparece no dia do início, e evento de vários dias que começa antes do período visível aparece também (o recesso de 22/12 a 05/01 olhado em janeiro, por exemplo).
- **Gantt:** coluna da lateral com `source` própria (`<mad-gantt-column field="cliente" source="cliente_nome">`) mostra o valor. Antes ficava vazia.
- **Gantt com agendamento automático:** ao arrastar uma tarefa, a barra do sucessor empurrado muda de lugar na hora. Antes só mudava depois de recarregar a página.
- **Tema ERP:** tema com cor própria pinta o trilho do menu, o item ativo e os botões com a cor do tema, e a fonte escolhida no tema vale no layout ERP. Antes o trilho saía vermelho e a fonte ficava sempre IBM Plex Sans.
- **Login, variante 2:** o painel da marca segue a cor da marca do tema, ou a cor de painel própria do login. O azul-marinho continua como padrão.
- **Tema escuro:** sem logo próprio para o modo escuro, o logo do cabeçalho aparece em versão clara e fica legível sobre o fundo escuro.
- **Instalação e Preferências:** em servidor publicado com pastas de versão (o `.env` de cada versão aponta para um `.env` compartilhado), o que o instalador e as Preferências gravam vai para o arquivo compartilhado e continua valendo depois do próximo deploy.
- **PDF:** desenho SVG embutido numa imagem sai no tamanho da caixa da imagem. Antes podia sair maior, transbordar e ficar por baixo do texto seguinte.
- **Chat IA:** a tabela da resposta mostra rótulos legíveis ("Data agendada" em vez de DATA_AGENDADA) e não repete a coluna do número da chave estrangeira quando o nome já está ao lado.
- **Imagem, avatar e assinatura:** um conteúdo que não é imagem enviado num desses campos agora recusa o Salvar com o aviso no próprio campo. Antes a tela dizia "salvo" e a imagem antiga ficava no lugar. Imagens BMP e AVIF continuam aceitas.
- **Site:** o aviso de cada campo (`@error`) nas páginas do site volta a aparecer quando o envio do formulário é recusado.
- **Banco de dados (Postgres):** o banco que a instalação cria para o app, e o de cada empresa no modo multiempresa, passa a ler data escrita como `dd/mm/aaaa` na ordem dia/mês. Antes, `05/03/2026` numa consulta virava 3 de maio, sem erro.
- **Meus Dashboards:** um widget salvo cuja consulta deixou de funcionar continua mostrando o aviso no próprio cartão, mas não deixa mais um erro na aba Rede do navegador a cada abertura do painel.

### Atenção

- **Telas escritas à mão:** a propriedade pública de tipo inteiro terminada em `Id` (`public ?int $clienteId`) não é mais preenchida pelo navegador. Se a tela liga uma delas a um campo de filtro, declare o nome em `_bindableStateProps()`.
- **Método estático pela URL:** o método `public static` chamado pela URL tem de aceitar o pedido no 1º parâmetro (sem tipo, `array` ou `mixed`), e os demais parâmetros têm de ser opcionais. Fora disso, a URL responde 404.
- **Campos de data:** o método de mudança do campo de data e a propriedade da tela com o mesmo nome agora recebem a data no formato do banco (aaaa-mm-dd), também quando a propriedade nasce vazia. Código que lia esse valor como dd/mm/aaaa precisa ler no formato do banco.

## [5.221.0] — 2026-10-24

### Novidades

- **Usuários:** dá para entregar a tela Usuários a quem não é administrador para ele cadastrar a equipe. Essa pessoa só vê e marca os perfis liberados com "Pode ser atribuído por quem não é administrador", não vê as abas Grupos, Unidades e Programas, não enxerga a conta do administrador e não muda nome, e-mail, login, senha, "Ativo" nem horário de quem tem acesso que ela não poderia dar.
- **Perfis:** o interruptor "Pode ser atribuído por quem não é administrador" aparece sempre para o administrador, com ou sem Licenciamento, e vale também para o administrador da unidade.

## [5.220.0] — 2026-10-24

### Melhorias

- **Tema:** visual das telas mais limpo. Cartões sem sombra e com cantos mais arredondados, botões e campos na fonte do tema (antes alguns saíam em Arial) e foco do campo na cor do sistema.
- **Listagem (grid):** cabeçalho sem caixa alta, linhas sem zebra, ações da linha só com o ícone, busca com lupa e paginação mais discreta. A linha destacada por condição fica com fundo leve e a barra colorida ao lado.
- **Dashboard:** cartões de indicador com rótulo sem caixa alta e o valor no mesmo tamanho em todos os cartões, com algarismos alinhados; a barra de filtros vira uma faixa só, sem caixa dentro de caixa.
- **Formulário:** rótulos mais leves, ícone do cabeçalho da página sem círculo nem traço ao lado, selos sem borda (com ponto colorido dentro da listagem) e botões da cortina separados dos campos por uma linha.

### Atenção

- **Tema:** quem tem CSS próprio contando com o cabeçalho da listagem em caixa alta, a sombra dos cartões, a zebra das linhas ou a borda nas ações da linha pode precisar ajustar. Pelo editor de temas dá para voltar a zebra, o fundo, o tamanho e o peso do cabeçalho (**Tabelas (DataGrid)**), o ícone do cabeçalho da página (**Alturas e densidade**) e a sombra dos painéis (**Painéis / Cards**); a caixa alta só por CSS próprio.

## [5.219.2] — 2026-10-24

### Correções

- **Site público:** a cor escolhida no editor de temas não chegava ao site — botões, destaques e o menu do site ficavam no vermelho padrão com qualquer tema. Agora o site usa a cor primária do tema padrão do projeto, e a tela de login dividida (modelo 6) também. Uma cor de marca definida na aba Login do tema continua valendo primeiro.

## [5.219.1] — 2026-10-24

### Correções

- **Listagem:** com outra tabela ligada no `onSearch` (um join, por exemplo para ordenar pelo nome do grupo), filtrar, buscar ou ordenar por uma coluna que existe nas duas tabelas dava "column reference is ambiguous". Se as duas tabelas tinham lixeira, a listagem nem abria. Agora vale a coluna da tabela da listagem.

## [5.219.0] — 2026-10-24

### Novidades

- **Grupos › API:** nova opção **Vale para todos os usuários** na aba API do grupo: quem entra pela API recebe as rotas marcadas no grupo sem precisar estar nele. As telas do grupo continuam só para quem é dele, e senha, duas etapas, unidade, horário de acesso e plano da unidade valem igual. A opção pede `php artisan migrate` (ou o Deploy completo); também dá para ligar com `php artisan mad:api-abilities <grupo> --all-users=on`.

### Correções

- **Formulários:** salvar de novo um registro com uma lista marcada (como as Permissões da API do Grupo) mostrava "Valor não gravado" mesmo com tudo gravado.

## [5.218.1] — 2026-10-24

### Correções

- **Central de Comando:** no card Menu, sistemas publicados antes de 23/10 continuavam com "Falha ao atualizar menus" e nenhum menu era gravado, mesmo com o Mad Framework em dia. Agora basta atualizar o Mad Framework pelo card e rodar o Menu de novo, sem republicar o sistema.

## [5.218.0] — 2026-10-24

### Novidades

- **Grupos:** a aba **API** do grupo passa a receber o que for marcado em **Grupos de permissão** no MadBuilder, a cada publicação. Se o administrador mudou a aba API no sistema, a publicação não sobrescreve aquele grupo, e desmarcar tudo no sistema corta o acesso de vez.

### Melhorias

- **Tokens de API:** cada sessão de login pela API aparece numa linha só. Antes, cada renovação do acesso deixava mais uma linha "Revogado" na lista e no contador de revogados; esses tokens trocados saem da tela e, depois de vencidos, do banco. Token criado à mão e sessão encerrada continuam aparecendo, e a coluna **Último uso** cabe inteira em telas de 1400 px.

## [5.217.0] — 2026-10-24

### Novidades

- **Preferências:** em Segurança, "Quem gera acesso MCP" escolhe entre todos os usuários e só o administrador do sistema.

### Correções

- **Meu perfil:** num app com licenciamento, todo usuário das empresas clientes via a aba "Acesso MCP" e gerava o próprio token. Agora a aba e a geração ficam só com o administrador do sistema, e o token que outra pessoa já tinha gerado deixa de funcionar.
- **Meu perfil:** a aba "Acesso MCP" listava um token do assistente a cada login, e "Revogar todos" derrubava o assistente aberto. Agora ela mostra e revoga só os tokens gerados ali.

### Atenção

- **Acesso MCP:** app com licenciamento passa a liberar a aba só ao administrador do sistema. Para deixar como antes, escolha "Todos os usuários" em Preferências › Segurança.

## [5.216.0] — 2026-10-23

### Novidades

- **API REST:** login pela API com usuário e senha: `POST /api/auth/login` devolve um token de acesso (60 min) e um de renovação (30 dias), com verificação em duas etapas por e-mail ou aplicativo autenticador, renovação, saída e `GET /api/auth/me`. Nasce fechado: só funciona depois de liberar a API em pelo menos um grupo.
- **Grupos:** aba API no cadastro do grupo para marcar quais rotas da API quem é do grupo alcança pelo login da API. Tirar a pessoa do grupo corta o acesso no pedido seguinte. A listagem de grupos mostra quantas permissões de API cada um dá.
- **Tokens de API:** selo Login ou Manual em cada token, com o dispositivo e o endereço de quem entrou pelo login, e o total de sessões de login ativas. Revogar um token de login encerra a sessão inteira.

### Melhorias

- **Login:** usuário inexistente, inativo ou com senha errada recebe a mesma resposta, no mesmo tempo, e o aviso de redefinir a senha das contas antigas só aparece para quem acertou a senha.

### Correções

- **API REST:** com o licenciamento ligado, um token de API continuava valendo na unidade em que o vínculo do usuário tinha sido desativado. Agora é recusado.

### Atenção

- **API REST:** rota com `mad.api` sem permissão declarada só aceita o token do login pela API de quem tem "Todas as rotas da API" (`*`). Declare a permissão nas rotas que o app externo usa, como `mad.api:pedidos.read`. Os tokens manuais seguem como antes.

## [5.215.0] — 2026-10-23

### Novidades

- **Banco de dados:** chamar stored procedure e function do banco pelo `StoredRoutine`, sem escrever o SQL de cada banco: `StoredRoutine::call('sp_fechar_mes', [$mes])` devolve as linhas da procedure (ou, se ela só preenche parâmetros de saída, os valores deles), `StoredRoutine::value('fn_saldo', [$id])` devolve o valor da function e `StoredRoutine::rows('fn_extrato', [$id])` devolve as linhas de uma function que retorna tabela (PostgreSQL). Funciona em MySQL, MariaDB e PostgreSQL; no SQLite, que não tem procedure, aparece uma mensagem dizendo isso.

## [5.214.0] — 2026-10-23

### Correções

- **API REST:** com o token de uma empresa, a rota que grava um cadastro aceitava a chave de um registro de outra empresa (o `paciente_id` de um paciente da empresa 3, por exemplo), de outra unidade ou que não existe. Agora a gravação é recusada com 422 e o erro no campo (`errors.paciente_id`), no mesmo formato das outras validações da API, e nada é gravado. Vale também para a rota escrita à mão que grava com `create()` ou `save()`.
- **Webhooks:** num webhook por unidade, o que o handler grava com a chave de um cadastro de outra empresa ou unidade é recusado e a entrega fica com falha, com a mensagem do campo no histórico.

### Atenção

- **API REST e webhooks:** o token grava só na unidade dele. `unit_id` de outra unidade no corpo, mesmo de uma que o usuário do token acessa, passa a ser recusado com 422; emita um token para cada unidade. Comandos, filas, agendador e seeds que fixam a empresa ou a unidade por código continuam sem essa conferência.

## [5.213.2] — 2026-10-23

### Correções

- **Formulários:** quem alterava a requisição do Salvar conseguia trocar o arquivo de `<mad-file-field>` pelo caminho de um arquivo de outra empresa ou de outro registro, e o link de download passava a abrir esse arquivo. Agora o campo de arquivo só aceita o arquivo enviado no próprio Salvar, o arquivo que o registro já tinha ou a remoção; outro caminho, ou um conteúdo em `data:` posto no lugar dele, é ignorado.
- **Formulários:** a mesma regra vale para `<mad-image-field>`, `<mad-avatar-field>`, `<mad-signature-field>` e `<mad-multi-file-field>`, e para as colunas de arquivo das linhas de `<mad-field-list>` e `<mad-detail-form>`. Nos campos de imagem, avatar e assinatura a imagem nova escolhida ou desenhada continua chegando normalmente. Também na tela que grava por conta própria: `getData()`, `getDataRaw()`, `get()` e `validate()` não devolvem o caminho trocado.

### Atenção

- **Formulários:** o caminho de um campo de arquivo não é mais aceito quando vem do navegador. Tela que punha um caminho no campo por JavaScript (`MadWire.call(..., {arquivo: 'uploads/...'})`) deve pôr o valor pelo código da tela, com `$this->form->set('arquivo', $caminho)`.

## [5.213.1] — 2026-10-23

### Correções

- **Radio:** o campo Radio com as opções cadastradas no painel do Studio derrubava a tela com "Erro ao abrir a tela" (foreach() argument must be of type array|object, string given). Agora as opções aparecem e a opção escolhida é conferida como nas outras listas.

## [5.213.0] — 2026-10-23

### Correções

- **Formulários:** num app com várias empresas ou unidades, quem alterava a requisição do Salvar conseguia gravar a chave de um cadastro que não enxerga, como o paciente de outra empresa ou o profissional de uma unidade sem acesso. Agora a gravação é recusada com "A opção escolhida não está na sua lista ou não existe mais." no campo.
- **Formulários:** o valor de `<mad-dbcombo-field>`, `<mad-dbunique-search-field>` e `<mad-dbradio-field>` tem de estar na lista que o campo mostra, com o `:filters` e o `depends-on` da tag. Antes, o profissional inativo que o filtro esconde entrava se a requisição fosse alterada.
- **Formulários:** `<mad-select-field>` e `<mad-radio-field>` com lista fixa (`:items`, `:options` ou `<option>` na tag) também conferem a opção escolhida. Antes, `tipo=xpto` numa categoria Receita/Despesa era gravado.
- **Formulários:** a conferência vale também para a tela que grava por conta própria: ao ler o formulário com `getData()`, `getDataRaw()`, `get()` ou `validate()`, a opção fora da lista vira erro no campo antes de chegar ao código.

### Atenção

- **Cadastros:** código que grava de propósito a chave de um cadastro fora do alcance de quem está logado (uma consolidação entre empresas, por exemplo) passa a ser recusado. Declare a coluna no model em `protected static array $madReferencesOutsideScope = ['coluna_id'];` ou grave dentro de `ScopedReferences::without(fn () => $registro->save())`.
- **Formulários:** a opção escolhida tem de ter saído do servidor: a lista da tag, `setItems()`, `reloadCombo()`, `reloadRadio()` ou `addComboOption()`. Opção que o JavaScript da tela acrescenta sozinho a um campo que já tem lista é recusada; mande-a por um desses caminhos.

## [5.212.1] — 2026-10-23

### Correções

- **Central de Comando:** no card Menu, "Aplicar menus" falhava sempre com "Falha ao atualizar menus" e nenhum menu era gravado (o mesmo acontecia quando o agente do app sincronizava os menus). Agora os menus do MadBuilder são aplicados de novo.

## [5.212.0] — 2026-10-23

### Novidades

- **Webhooks recebidos:** num SaaS com webhook por unidade, o admin de cada empresa cliente agora abre Administração › Webhooks recebidos e gera sozinho a chave e o segredo do endereço da própria empresa. Ele vê só os webhooks e as entregas da empresa dele, nunca os do dono do sistema. Antes, só o dono chegava nessa tela e tinha de gerar a chave de cada cliente.

## [5.211.1] — 2026-10-23

### Correções

- **Lista de itens:** o botão de ação da linha (`<mad-field-list-action>`) com o "On Click" preenchido no Studio não fazia nada ao ser clicado. Agora chama o método da tela.
- **Lista de itens:** num cadastro aberto em cortina lateral, a ação da linha dava "Método não permitido": o clique ia para a tela de trás. Agora vai para o cadastro.
- **Lista de itens:** o valor que o método da ação da linha põe numa coluna (`$this->form->set('coluna[]', $valor)`) não aparecia. Agora entra na linha clicada e vai junto no Salvar.

## [5.211.0] — 2026-10-22

### Novidades

- **Layout:** `<mad-page-header>` ganha `subtitle`, uma linha curta sob o título dizendo o que a tela resolve. No tema ERP sai em 13 px na cor suave.
- **Layout:** os itens do topo (apps, busca, notificações, e-mail, chat e tema escuro) podem ser ligados ou desligados no tema (`layout.topbar`) ou no `.env` (`MAD_TOPBAR_*`). No tema ERP, sem configuração, some o que o app não usa.
- **Listagem (grid):** `<mad-grid>` ganha `density` (altura da linha), `truncate` (texto longo em 1 linha, com o texto inteiro ao parar o mouse), `header-icons="hover"` e `actions-inline` (as ações que passam do limite vão para um menu ⋮).
- **Listagem (grid):** `<mad-col>` ganha `lines` (linhas antes de cortar), `subtitle-field` (segunda linha menor sob o valor) e `code-field` (código sob o valor). As ações ganham `show-label`, que mostra o texto ao lado do ícone.
- **Listagem (grid):** no celular cada registro vira um cartão com número, título, até 3 "Rótulo: valor", selos e o menu ⋮; tocar no cartão abre o registro. Padrão no tema ERP; nos outros, `mobile="cards"`.
- **Listagem (grid):** `card-columns="numero,assunto,status"` escolhe as colunas do cartão do celular; as outras ficam só na tabela do computador.
- **Listagem (grid):** `footer="auto"` tira o rodapé "1–1 de 1" quando tudo cabe numa página (padrão no ERP), e `compact` deixa a lista curta de painel sem o botão tabela/cartões.
- **Listagem (grid):** no celular a barra de filtros vira o botão "Filtros (n)", que abre os filtros um por linha. Padrão no ERP; nos outros temas, `mobile="button"` no `<mad-grid-filters>`.
- **Upload:** no celular o campo que aceita imagem oferece "Tirar foto", com a câmera de trás. Padrão no tema ERP; nos outros, `camera`.
- **Dashboard:** `<mad-kpi-card>`, `<mad-metric-card>` e `<mad-db-metric-card>` ganham `context`, uma linha curta sob o valor que diz se o número está bom ou ruim ("R$ 5,1M previsto", "2 vencem esta semana").
- **Dashboard:** `click-filter="status=Aberto"` faz o card filtrar a lista da tela, e clicar de novo limpa; `click-target="Tela"` abre outra tela.
- **Dashboard:** `theme="brand"` nos gráficos desenha com as cores do tema do app (a cor primária e tons dela), grade clara e a fonte do app. `theme="classic"` mantém o visual de sempre.
- **Dashboard:** `stacked="parts"` no `<mad-db-chart type="bar">` mostra uma barra só, com um pedaço por categoria (farol, status) e o valor de cada um na legenda.
- **Dashboard:** `bar-max-width` limita a largura da barra, e `empty-text` troca o texto do gráfico sem dados.
- **Formulário:** `<mad-form read>` mostra a ficha em leitura, com rótulo e valor no lugar dos campos, para quem só consulta o registro. `read="filled"` mostra só os preenchidos; pelo código, `$this->form->readMode()`.
- **Detalhe:** `<mad-callout>` ganha o botão da ação à direita do texto (`action-label` com `action` ou `action-href`), a faixa de próximo passo da ficha.
- **Detalhe:** `<mad-display-field>` ganha `options` (mostra o nome da opção, não o código gravado), `hide-empty` (o vazio não aparece) e `format="bool"` (Sim/Não).
- **Gantt:** o `<mad-gantt>` abre no zoom em que o projeto inteiro cabe na tela (Dia, Semana, Mês ou Ano). Com `zoom` fixo, o zoom escolhido continua. Quando hoje fica fora do projeto, abre no começo dele, com qualquer zoom.
- **Gantt:** botão "Caber tudo" (`fit-btn`) volta ao zoom que mostra o projeto inteiro, e `compact-columns` deixa na lista lateral só as colunas que cabem, com um botão para mostrar todas. Os dois vêm ligados no tema ERP.
- **Tema:** logo próprio para a faixa do topo no celular (`layout.images.headerLogoMobile`), por exemplo a versão branca do logotipo sobre a cor da marca.

### Melhorias

- **Tema:** no tema ERP o cabeçalho da página fica direto sobre o fundo cinza, sem cartão nem faixa de outra cor abaixo de página curta; título maior, campos e botões na mesma altura (36 px) e o filtro vira um cartão.
- **Tema:** no tema ERP a ficha em leitura tem rótulo pequeno e discreto com o valor em destaque, e no celular fica em 2 colunas quando cabe.
- **Tema:** no tema ERP o Gantt ocupa a altura que sobra na tela, também dentro de uma aba, e em tela estreita a barra fica enxuta.
- **Tema:** no celular, a faixa do logo do tema ERP ocupa a largura toda na cor da marca, com o logo num cartão branco.
- **Listagem (grid):** no tema ERP a grade fica sem zebra, com divisória clara entre linhas e destaque neutro ao passar o mouse, no lugar da cor da marca.
- **Listagem (grid):** no tema ERP a linha fica numa altura só: texto longo em 1 linha com reticências e no máximo 2 ações na linha, o resto no menu ⋮ (fecha com Esc, abre um por vez, para dentro da listagem e para cima na última linha). Os outros temas só mudam com os atributos novos.
- **Listagem (grid):** no tema ERP os ícones de ordenar e filtrar aparecem ao passar o mouse, na cor do cabeçalho, e valores e números ficam à direita com os algarismos alinhados.
- **Listagem (grid):** com o texto longo cortado (padrão no tema ERP), a coluna do título fica com a sobra da largura e sai inteira quando cabe, em vez de cortar tão cedo quanto as colunas curtas, e nomes e setores curtos quebram entre palavras em vez de cortar no meio. `<mad-col grow>` escolhe outra coluna para isso.
- **Dashboard:** no tema ERP os três cards de indicador ficam com o mesmo visual compacto, e o valor longo encolhe para caber numa linha em vez de quebrar ("R$" em cima, "830,00" embaixo).
- **Dashboard:** no tema ERP, `<mad-kpi-strip>` sem `cols` põe de 4 a 7 cards por linha sem sobra (8 cards = 4+4) e 2 por linha no celular; a faixa aceita também `<mad-metric-card>`.
- **Dashboard:** no tema ERP os gráficos seguem a marca por padrão: tons da marca e cinzas, com contraste no claro e no escuro (verde, âmbar e vermelho ficam para status, com `colors`), barras de no máximo 48 px, grade e eixos em cinza claro e a fonte do app.
- **Layout:** no tema ERP, entre 993 e 1599 px o painel do módulo começa recolhido e abre por cima da tela ao clicar no módulo. O botão no canto do painel o deixa fixo.
- **Layout:** a trilha do topo mostra o caminho até a tela (Módulo / Grupo / Item) e, numa ficha, só o código dela, sem repetir o título do cabeçalho. Quando falta espaço, encolhe o meio.
- **Menu:** no tema ERP, os itens dentro de um grupo usam a mesma letra dos de primeiro nível, com recuo. A Administração ganhou ícone próprio, diferente do Início.

### Correções

- **Listagem (grid):** no tema ERP o cabeçalho da grade respeita as cores escolhidas no tema. Antes o fundo ficava sempre cinza e um texto branco escolhido no tema sumia.
- **Tema:** no tema ERP a barra de progresso do topo segue a cor da marca (era sempre azul).
- **Layout:** `<mad-card title="..." icon="...">` aparecia sem o título e sem o ícone. Agora `title` vale como `header`, com o ícone antes dele.
- **Layout:** os avisos no topo da tela cobriam o cabeçalho e as abas do módulo. Agora aparecem logo abaixo deles.
- **Upload:** a área de soltar do campo de arquivo mostrava o tipo técnico ("image/*", ".pdf"). Agora mostra "Imagens", "PDF".
- **Dashboard:** `colors` com nome de tom (`success`, `warning`, `danger`, `orange`) pintava as fatias e barras de preto. Agora usa a cor do tema.
- **Dashboard:** rótulo de pizza e donut que não cabia saía cortado ("Próximo do ..."). Agora vai inteiro para a legenda, ao lado do gráfico ou embaixo no celular.
- **Dashboard:** pizza ou donut só com zeros desenhava um anel meio a meio, e o aviso de sem dados ficava no topo do card com um vazio embaixo. Agora os dois mostram o aviso no meio, na altura do gráfico.
- **Reatividade (MadWire):** depois de ativar um card de indicador pelo teclado (Enter), o foco voltava para o começo da página. Agora continua no card, e o mesmo vale para outros botões sem id que a tela redesenha.
- **Combo:** select e combo somente leitura apareciam apagados, com cara de campo quebrado. Agora leem como o campo de texto travado, e o desabilitado não mostra mais a seta nem o calendário.
- **Detalhe:** `<mad-display-field>` com valor sim/não mostrava "1" ou "—". Agora mostra Sim ou Não.
- **Gantt:** o zoom Ano mostrava os anos inteiros, de janeiro a dezembro: um projeto de junho a março ficava entre meses vazios e com barra de rolagem. Agora vai do mês da primeira tarefa ao da última.
- **Gantt:** no celular, o gráfico abria com a marca de hoje fora da tela. Agora hoje fica a cerca de um quarto da largura visível.
- **Menu:** a seta dos grupos do menu lateral apontava para cima com o grupo fechado e para a esquerda com ele aberto. Agora aponta para baixo fechado e para cima aberto.
- **Menu:** recolher o menu lateral escondia também as abas do módulo no topo da tela.

### Atenção

- **Gantt:** sem `zoom`, o gráfico agora abre no zoom automático (o projeto inteiro na tela). Para continuar abrindo em Dia, use `zoom="day"`.

## [5.207.0] — 2026-10-22

### Melhorias

- **Login:** quem já entrou e abre o endereço do sistema, `/app` ou a tela de login vai direto para a tela inicial, em vez de ver o formulário de login outra vez. Sair, recarregar permissões e entrar com outro usuário continuam funcionando pelo login.
- **Modo Vibe:** o app de teste aberto no Studio passa a ligar clique no app ao componente da tela, entrada sem senha e controle do agente também nas páginas de erro. Esses recursos só valem no Teste Online: no app publicado nada muda.

## [5.202.0] — 2026-10-22

### Novidades

- **Usuários › Entrar como:** enquanto o administrador acessa a conta de outra pessoa, uma faixa no topo da área de trabalho avisa "Você está acessando como {nome}" com o link "Voltar para minha conta". A volta não pede a senha de novo, abre a tela de Usuários e fica registrada no log de acesso (a linha da personificação ganha a hora de saída). Vale nos temas notch e ERP, claro e escuro, e no celular.
- **Usuários › Entrar como:** só volta quem realmente entrou como a outra pessoa, e só se a conta dele continuar ativa e com a permissão "Impersonar"; senão a sessão é encerrada e o login explica o motivo. "Recarregar" no menu do usuário não perde mais a volta.

### Melhorias

- **Chat IA:** quando o assistente não pode responder (chat desligado no projeto, plano sem o Chat IA, franquia ou cota de uso esgotada), o aviso passa a levar o motivo e a hora em que volta, e o chat embutido mostra ao usuário o que fazer em vez de "tente novamente".

### Correções

- **Chat IA:** no app que usa o modelo servido pelo MadBuilder (sem chave de IA própria e sem Coding Plan), o assistente agora enxerga as tabelas liberadas no Configurador MCP, mostra tabelas e gráficos, lembra da conversa e pede confirmação antes de gravar. Antes ele respondia só à frase, como um chatbot genérico: "liste os setores cadastrados" voltava setores da economia em vez dos do sistema.
- **Assistente:** o painel lateral agora empurra a tela em vez de cobri-la: a área de trabalho encolhe e a tabela continua inteira à vista; ao fechar, a tela volta à largura cheia. Em tela estreita ele abre por cima, com fundo escurecido, e um clique no fundo fecha.
- **Assistente:** a etiqueta ao lado do título mostra o perfil da pessoa no sistema (ex.: "RH") e some quando não há um; o administrador não vê mais "Admin".

## [5.201.0] — 2026-10-21

### Novidades

- **Unidades:** "Dados da unidade" — CNPJ, inscrição estadual, endereço, certificado digital — numa tabela do próprio projeto, uma linha por unidade. Ligado pela plataforma (só com Multi-unidade), a lista de Unidades ganha a ação **Dados** e o formulário da unidade, o botão **Dados da unidade**: na primeira vez abre o cadastro novo já ligado à unidade, mesmo sem o campo na tela; depois, a edição. Com alteração não salva na unidade, o botão pergunta antes de descartar. Quando os dados são de cada empresa (banco por empresa, ou tabela separada por empresa), só aparecem as unidades da empresa em que se está. O código das telas lê os dados da unidade ativa para nota fiscal ou cabeçalho de PDF. Sem a configuração, a tela Unidades fica como estava.

## [5.200.2] — 2026-10-21

### Correções

- **Grade:** o selo de um campo Sim/Não (`badge="1:success:Ativo|0:danger:Inativo"`) saía como uma pílula cinza vazia nas linhas desligadas quando o campo vinha entre chaves (`field="{ativo}"`, como o Studio grava). Agora a linha desligada mostra o rótulo certo na grade, nos cartões, depois de salvar a linha, no PDF e na planilha.
- **Selo:** o mapa aceita as duas grafias de um campo Sim/Não — `1`/`0` ou `true`/`false` — seja qual for a que o banco entregar, também no `<mad-display-field badge>` e no `<mad-detail-form>`.
- **Selo:** a variante `muted` (o "Não" que o Studio gera, `0:muted:Não`) ganhou cor neutra, no tema claro e no escuro; antes saía sem estilo.

## [5.200.1] — 2026-10-21

### Correções

- **Listagem (grid):** a máscara da quebra (`group-mask`) e o rótulo do subtotal (`group-total-label`) passam a mostrar campos calculados do Model, como `{status_nome}`. Antes a banda e o subtotal saíam com o texto "{status_nome}" em vez do valor.

## [5.200.0] — 2026-10-21

### Novidades

- **Tema:** a tela de login atende aos controles novos do editor de temas (Login › Avançado): fundo e texto do painel da marca, campos, links e cartão do formulário, e os detalhes do painel da variante 6. Tema sem esses controles mostra o login igual ao de antes.

## [5.199.0] — 2026-10-21

### Novidades

- **Campos:** `<mad-comments>` ganha `date-relative`: o comentário recente aparece como "há 5 min", "ontem" ou "há 3 dias", e a data completa fica na dica ao passar o mouse. Sem valor vale para os últimos 7 dias; `date-relative="3"` muda o prazo.

## [5.198.5] — 2026-10-21

### Correções

- **Listagem (grid):** a `<mad-tree-view :items>` com `display="{nome}"` (ou a máscara `display="{codigo} - {nome}"`) e a `<mad-pivot-table :data>` com `<mad-pivot-field field="{nome}">` agora mostram os valores. Antes a árvore saía sem os nomes dos nós e a coluna da tabela dinâmica vinha vazia.

## [5.198.4] — 2026-10-21

### Correções

- **App gerado:** app em hospedagem que tranca o PHP na pasta do app (como o Teste Online) voltou a subir. Na 5.198.0 ele parava no boot com "Migrations falharam".

## [5.198.3] — 2026-10-21

### Correções

- **Listagem (grid):** na `<mad-data-table :items>` (dados de array), a coluna escrita com chaves, como `field="{situacao}"` ou `field="{item} ({qtd})"`, agora mostra o valor. Antes a célula saía vazia.

## [5.198.2] — 2026-10-21

### Correções

- **Formulário:** quando a lista do `<mad-db-blocks>` ou do `<mad-comments>` não consegue carregar (erro no banco), o bloco agora mostra "Não foi possível carregar os dados" e o erro fica registrado. Antes aparecia como lista vazia, sem nenhum aviso.

## [5.198.1] — 2026-10-21

### Correções

- **Formulário:** em app com várias unidades, o que se grava junto com um registro de outra unidade (linha da Lista de itens ou do Detail Form, anexo do Upload, arquivo de uma linha, opções marcadas numa seleção gravada em tabela) agora fica na unidade do registro. Antes ia para a unidade ativa de quem salvava, e a filial deixava de ver.

## [5.198.0] — 2026-10-21

### Novidades

- **Formulário:** a data de cada comentário do `<mad-comments>` agora sai no formato do idioma e no fuso do app (21/10/2026 13:28), não mais como o banco devolve. A nova prop `date-format` (formato PHP, ex.: `d/m H\hi`) troca o formato.

## [5.197.12] — 2026-10-21

### Correções

- **Formulário:** em app com várias unidades, o comentário do `<mad-comments>` (e o item do `<mad-db-blocks>`) agora fica na unidade do registro em que foi feito. Antes ia para a unidade ativa de quem comentava, e a filial não via o comentário do próprio chamado.

## [5.197.11] — 2026-10-21

### Correções

- **Dashboard:** no `<mad-map>` montado só com `<mad-map-layer>`, a legenda não mostra mais a camada vazia "Camadas 1 · 0" e passa a listar as cores do `:color-map` de cada camada. Com `cluster`, marcadores de camadas diferentes no mesmo ponto agora se agrupam, em vez de um cobrir o outro.

## [5.197.10] — 2026-10-21

### Correções

- **Kanban:** o filtro escrito no `stageQuery()` da tela agora vale nas colunas do quadro. Antes o método que o gerador cria era ignorado e todas as etapas da tabela apareciam.

## [5.197.9] — 2026-10-21

### Correções

- **Gantt:** `color-field` agora pinta a barra da tarefa, o resumo, o marco e o minimapa, com prioridade sobre a cor da fase. Antes a cor aparecia só na lista e no kanban, e toda barra saía na cor da fase.

## [5.197.8] — 2026-10-21

### Correções

- **Formulário:** no PostgreSQL, a tela de cadastro novo não abria quando um combo, uma lista de itens, uma grade filha ou um bloco tinha `:filters` com o registro ainda vazio, como `[['contrato_id', '=', $recordId]]`. Agora a tela abre e o campo não lista nada até o registro existir.

## [5.197.7] — 2026-10-21

### Correções

- **Workflow:** na tela Substitutos, quem não é administrador vê só o próprio nome no campo Titular, e um período que cruza outra substituição ligada do mesmo titular é recusado com aviso. Antes a escolha de outro titular era trocada em silêncio e o cadastro repetido passava.
- **Menu:** Substitutos saiu do menu Administração e foi para o menu do usuário (foto no canto). O menu Administração deixa de aparecer para quem só tinha acesso a essa tela.

## [5.197.6] — 2026-10-21

### Correções

- **App gerado:** num container (Teste Online, hospedagem com Traefik), o registro de acessos e a decisão do workflow gravavam o IP interno do Docker (172.18.0.1) no lugar do IP de quem acessou, também com `TRUSTED_PROXIES=*`. Agora gravam o IP do visitante, e quem acessa de outra rede não consegue informar um IP falso.

## [5.197.5] — 2026-10-21

### Correções

- **Usuários:** uma senha gravada por código próprio do app (tela, rotina, carga de dados ou o agente) ficava no banco como foi digitada, legível por quem abrisse a tabela, e esse usuário não conseguia entrar. Agora toda senha atribuída ao usuário é guardada protegida e o login funciona. Senhas já protegidas e os fluxos de troca, convite e cadastro continuam iguais.

## [5.197.4] — 2026-10-21

### Correções

- **Cortina lateral:** no Safari, o primeiro clique em "Novo" (ou "Editar") de uma listagem mostrava a barra de carregando e não abria nada, e o clique seguinte abria o cadastro anterior — depois de trocar de tela pelo menu, o "Novo" de Estados abria o cadastro de Cidades. Agora a cortina abre no primeiro clique, com o cadastro da tela certa, em qualquer navegador.

## [5.197.3] — 2026-10-21

### Correções

- **Formulário:** o "Comentar" do `<mad-comments>` agora grava o usuário logado na coluna do autor (`author-field`). Antes, dentro de um formulário, o comentário podia falhar com "Um campo obrigatório ficou sem valor" e não gravava.

## [5.197.2] — 2026-10-21

### Correções

- **Campos:** a coluna de seleção somente leitura da lista de itens (`<mad-field-list-column type="select" :readonly="true">` ou `readonly-when`) agora parece somente leitura: sem a seta, com o fundo apagado, e não abre a lista ao clicar.

## [5.197.1] — 2026-10-21

### Correções

- **Dashboard:** o card de comparação gerado pelo Studio num painel sem período não mostra mais variação falsa (ex.: "↓ 100%"). Sem período anterior para comparar, o card mostra só o valor.

## [5.197.0] — 2026-10-21

### Novidades

- **Calendário:** o `<mad-gantt>` ganha `tooltip-field` (texto a mais na dica da barra), `badge-field` (selo ao lado da barra) e `class-field` (classe CSS da barra), por tarefa. Cada um aceita uma coluna ou um accessor do Model.

## [5.196.7] — 2026-10-21

### Correções

- **Formulário:** a tela que lê o formulário inteiro (`getData()`) e grava o campo por conta própria não abre mais o aviso falso "Valor não gravado". E esse aviso não cobre mais a mensagem da própria tela na mesma resposta.

## [5.196.6] — 2026-10-21

### Correções

- **Workflow:** no Teste Online e em hospedagem com Docker, a decisão do workflow e o registro de acessos gravam o IP de quem acessou, e não mais o endereço interno 172.18.0.1 igual para todos.

## [5.196.5] — 2026-10-21

### Correções

- **Formulário:** em `<mad-comments>`, o autor do comentário aparece pelo nome do usuário do sistema, e não mais como "Usuário #3", quando os usuários ficam num banco e os comentários em outro.

## [5.196.4] — 2026-10-21

### Correções

- **Permissões:** botão que abre outra tela num método (`<mad-btn navigate="Tela" method="onEdit">`), ação de linha que navega e ação em lote com `target` saem cinza com "Sem acesso a esta tela" quando o perfil não tem a tela de destino. Antes ficavam ativos e o clique caía no aviso de acesso negado.
- **Listagem (grid):** com `row-click`, quando o perfil esconde a ação principal da linha, o clique na linha não dispara mais a ação seguinte: a linha fica sem clique, como já acontecia com a ação desabilitada.

## [5.196.3] — 2026-10-21

### Correções

- **Formulário:** `<mad-comments>` (e todo `<mad-db-blocks>`) dentro de um `<mad-form>` passou a funcionar. Antes o botão Comentar enviava o formulário da tela, que recarregava com erro; agora grava só o comentário, e o Salvar da tela não leva o que está na caixa de comentário.
- **Formulário:** comentários na cortina de edição do Gantt gravam ligados à tarefa aberta sem precisar de `record-id`. Antes saíam sem a tarefa e o banco recusava a gravação.

## [5.196.2] — 2026-10-21

### Correções

- **Dashboard:** num painel sem período (ou com período que a tabela não tem como filtrar), `<mad-kpi-card model=>` sem `:compare-query` mostrava uma variação que ninguém pediu, como "↓ 100%" num card de obras em execução. Agora o card mostra só o valor. O mesmo vale para `<mad-dashboard-metric-compare>`.
- **Dashboard:** com período por mês/ano numa tabela que só tem a coluna de data, a variação do card passa a comparar com o mês anterior, e não mais com a tabela inteira.

## [5.196.1] — 2026-10-21

### Correções

- **Kanban:** campo dentro de `<mad-kanban-filters>` que usa variável da tela ou `$that` (ex.: `:filters="$that->projetosVisiveis()"`) quebrava a tela com "Undefined variable". Agora funciona, e o combo do filtro pode listar só o que o usuário enxerga. Vale também para `<mad-grid-filters>` e `<mad-dash-filters>`, em todos os estilos.

## [5.196.0] — 2026-10-21

### Novidades

- **Dashboard:** `<mad-map>` mostra os registros de uma tabela como marcadores num mapa do OpenStreetMap, sem chave de API: cor por situação com legenda (`color-field` + `:color-map`), resumo ao passar o mouse (`title-field`, `popover-content`), clique que abre o registro (`click-target`), agrupamento (`cluster`) e até 4 camadas extras com `<mad-map-layer>`, ligadas e desligadas na legenda. Dentro de um painel, o período e os filtros do painel valem para o mapa; linha sem coordenada fica fora, sem erro.
- **Campos:** `<mad-map-field name="latitude" lng-name="longitude">` posiciona o registro no mapa: o usuário arrasta o pino, clica no mapa ou busca o endereço/CEP, e o formulário grava as duas colunas. Com `geocode-from="cep,cidade,uf"`, o mapa acha a posição sozinho quando o endereço é preenchido.

## [5.195.0] — 2026-10-21

### Novidades

- **Workflow:** substituto por período. Em Administração › Fluxos de aprovação › Substitutos, quem vai se ausentar indica quem decide as pendências de aprovação dele de uma data a outra; o administrador cadastra para qualquer um.
- **Workflow:** no período, o substituto vê as pendências do titular na Fila de Aprovação e decide "em nome de" quem ele substitui. A trilha guarda os dois nomes e o titular recebe um aviso de cada decisão tomada em nome dele.
- **Workflow:** aviso de pendência nova, lembrete de prazo e escalada vão para o titular e para o substituto vigente. Sem cadeia: o substituto do substituto não herda as pendências.

## [5.194.0] — 2026-10-21

### Novidades

- **Detalhe:** `<mad-comments>` ganha `internal-visible` para dizer quem vê os comentários internos (`:internal-visible="$ehDaEquipe"` ou `internal-visible="Classe::metodo"`). Quem não vê recebe o histórico sem as notas internas e comenta sempre como público.

## [5.193.5] — 2026-10-21

### Correções

- **Formulário:** a validação com a regra `date` recusava data válida digitada no `<mad-date-field>` ("não contém uma data válida") e comparava datas trocando dia e mês. Agora valida a data como ela é gravada, e `$this->form->get()` devolve a data no formato do banco também nos campos de uma cortina lateral.

## [5.193.4] — 2026-10-21

### Correções

- **Detalhe:** no `<mad-db-blocks>`, data e número do formulário do bloco não gravavam em PostgreSQL e MySQL ("Um dos valores informados não está no formato esperado"). Agora data dd/mm/aaaa e campo vazio são gravados como no formulário da tela, e data que não existe é apontada no campo.

## [5.193.3] — 2026-10-21

### Correções

- **Login (modo Dedicado):** quando a unidade do administrador apontava para uma empresa sem banco, ninguém entrava no app: o login pedia para provisionar, mas o Provisionar banco só abre depois de entrar. Agora quem tem acesso a Administração › Empresas vê **Criar o banco e entrar**: o banco da empresa é criado ali e o login segue (termos, verificação em duas etapas e troca de senha continuam valendo). Quem não tem esse acesso continua barrado, com o caminho de onde se cria o banco.
- **Unidades (modo Dedicado):** a empresa que ainda não tem banco aparece como "(sem banco)" no campo Empresa, e salvar uma unidade vinculada a ela é recusado com o aviso de criar o banco antes em Administração › Empresas › Provisionar banco. Unidade que já estava nessa empresa continua editável.

## [5.193.2] — 2026-10-21

### Correções

- **App gerado:** app novo nascia com três bancos de empresa de exemplo (`acme`, `globex` e `initech`) na pasta de bancos do modo Dedicado, e a empresa cadastrada com um desses nomes encontrava um banco já com dados de teste. Agora o app nasce sem nenhum banco de empresa.

## [5.193.1] — 2026-10-21

### Melhorias

- **App gerado:** inclui a melhoria do instalador da 5.190.0, que tinha ficado de fora da 5.193.0.

## [5.193.0] — 2026-10-21

### Novidades

- **Workflow:** o app pode reagir ao andamento da aprovação — fluxo concluído, decisão tomada, pendência criada, lembrete e escalada — criando um ouvinte na pasta de listeners, sem configurar nada. O aviso de fluxo concluído traz o registro já atualizado e a trilha de quem aprovou, quando, de onde e qual versão.

## [5.192.0] — 2026-10-21

### Novidades

- **Workflow:** o prazo de um passo pode ser contado em dias úteis, pulando fim de semana e os feriados da unidade do registro, com lembretes repetidos (por exemplo no 1º e no 2º dia útil sem resposta) e escalada no dia útil escolhido.
- **Workflow:** na escalada, quem tinha a pendência também é avisado, e os avisos de pendência, lembrete e escalada trazem o botão para abrir a fila de aprovação.

## [5.191.0] — 2026-10-21

### Novidades

- **Calendário:** prazos em dias úteis com `Mad\Support\BusinessDays` (somar, contar e conferir dia útil), pulando fim de semana e feriados. Sem configurar nada valem os feriados nacionais, inclusive Carnaval, Sexta-feira Santa e Corpus Christi.
- **Calendário:** feriados estaduais, municipais ou da empresa entram criando a classe `App\Services\HolidayProvider` no app. O feriado municipal só conta para a unidade em que vale.
- **Calendário:** o Gantt ganha `holidays="provider"` (destaca os feriados do app) e `holidays-unit` (calendário de qual unidade); sem `working-days`, o Gantt usa os dias úteis do app.
- **Workflow:** cada decisão passa a guardar o IP, o navegador e a versão do registro que foi aprovada. O mapa do fluxo (`<mad-wf-map>`) mostra isso na linha do tempo, ao lado de quem decidiu e quando.
- **Workflow:** com a coluna de versão do registro informada no fluxo (`hash_column`), uma aprovação sobre versão diferente da enviada é recusada e o fluxo é cancelado, com aviso ao solicitante. Um passo marcado com `hash_rebase` (correção pelo solicitante) aceita a versão nova.

## [5.190.0] — 2026-10-21

### Melhorias

- **Instalador:** quando o `.env` do sistema traz `INSTALL_TOKEN`, a tela de token do `/install` agora diz para usar esse valor (o mesmo que o MadBuilder mostra nas Configurações do projeto, em Segurança), em vez de mandar ler um arquivo no servidor que nem chegava a ser criado.

## [5.189.2] — 2026-10-20

### Correções

- **Listagem:** com o menu Vidro ou Flyout, o destaque da linha (`<mad-row-highlights>`) não pintava: só aparecia a barrinha à esquerda. Agora a linha, a célula e o cartão destacados ganham a cor também nesses menus, e a linha marcada na caixa de seleção volta a ficar marcada.

## [5.189.1] — 2026-10-20

### Correções

- **Botão:** um `<mad-btn>` com `label` e o texto também no corpo da tag mostrava os dois, como em "Novo Cliente Novo". Agora vale o `label`, igual ao que o Studio mostra. Selo ou ícone extra no corpo continuam aparecendo ao lado do texto.

## [5.189.0] — 2026-10-20

### Melhorias

- **Listagem com quebra:** a tela, o PDF e o Excel/CSV saem na mesma ordem. Com `group-by`, os grupos seguem a ordem da chave da quebra e o `order-by` (ou o clique no cabeçalho de outra coluna) ordena as linhas dentro de cada grupo; o mesmo grupo não aparece mais espalhado em vários pedaços pelas páginas. Ordenar pela própria coluna da quebra inverte a ordem dos grupos.
- **Listagem com quebra:** na listagem paginada, o grupo que continua de uma página para a outra mostra no cabeçalho a quantidade de registros e, no `group-total`, o subtotal do grupo inteiro — os mesmos números do Excel —, e não mais só os das linhas daquela página.

## [5.188.0] — 2026-10-20

### Correções

- **Banco por empresa (Dedicado):** a tabela nova do modelo de dados volta a ser criada no banco de cada empresa por **Sincronizar schema** e **Sincronizar todas** (Central de Comando › Migrations) e pelo `mad:tenant:provision`, também depois de uma publicação pelo Teste Online, que deixava a empresa com "1 faltando" e respondia "0 tabela(s) criada(s)". O que a empresa já tinha não é refeito: os dados das outras tabelas ficam como estavam.
- **Banco por empresa (Dedicado):** publicar o app agora atualiza também o banco de cada empresa. No fim do `php artisan migrate` do release, as tabelas novas do modelo de dados (inclusive a que vem no arquivo de criação regerado pelo Teste Online) e as linhas novas das tabelas de apoio compartilhadas chegam ao banco de cada empresa. Antes só o banco principal era atualizado, e a tela que usava a tabela nova quebrava para quem entrava na empresa. Sem empresa com banco dedicado, o migrate continua igual.
- **Central de Comando:** a sincronização das empresas diz quais tabelas criou, avisa a tabela que continua faltando e mantém a tela na aba Migrations (antes voltava para Visão geral quando criava algo). Coluna nova numa tabela que já existe no banco da empresa aparece como aviso e não é criada: ela pode ser só um nome trocado, e criá-la vazia separaria os dados.
- **`mad:tenant:migrate`:** agora leva ao banco de cada empresa as tabelas do modelo de dados e as linhas das tabelas compartilhadas (antes levava só as tabelas internas do framework). Diz, empresa por empresa, o que criou e o que deu aviso, e uma empresa com problema não impede as outras. O comando termina com erro quando alguma empresa falhou ou ficou com aviso. Para desligar a atualização automática no `migrate`, use `MAD_TENANT_SYNC_ON_MIGRATE=false`.

## [5.187.0] — 2026-10-20

### Melhorias

- **Exportar PDF:** listagem com coluna em HTML (um badge montado no transform, por exemplo) não é mais recusada por ter muitas linhas: acima de umas 100 linhas o PDF sai com o conteúdo dessas células em texto simples.
- **Exportar PDF:** o aviso de listagem grande demais agora diz o tamanho dela e quanto o PDF aceita, por exemplo "Esta listagem tem 25.000 linhas; o PDF aceita até 12.000".
- **Exportar PDF:** largura de coluna em `em`, `rem`, `ex` e `pc` também vale no PDF de listagens grandes.

### Correções

- **Exportar PDF:** coluna com largura em porcentagem (`width="12%"`) deixava gerar só umas 100 linhas em PDF, e em retrato as colunas com largura fixa podiam passar da margem direita. Agora a porcentagem vale também em listagens grandes, e larguras fixas que não cabem na folha encolhem na mesma proporção; onde cabem, o PDF fica igual ao de antes.

## [5.186.1] — 2026-10-20

### Correções

- **Exportação em PDF:** a listagem que exporta o PDF em retrato herdando o cabeçalho e o rodapé do projeto desenhados em paisagem perdia o logo, a paginação ("Página X de Y") e a data, e o título saía fora do lugar. Agora as faixas se ajustam à largura da folha, como o botão "Adaptar para esta página" do editor. Republique o projeto para aplicar.

## [5.186.0] — 2026-10-19

### Melhorias

- **Relatórios:** relatório sem paginação com muitas linhas abre na hora com as primeiras e carrega o resto conforme você rola, com subtotais, saldo e total geral do relatório inteiro. Antes, acima de alguns milhares de linhas, a tela pedia filtro ou falhava. Republique o projeto para aplicar.
- **Relatórios:** num relatório grande com quebra, clicar no cabeçalho de uma coluna ordena as linhas dentro de cada grupo, e os grupos seguem a ordem da quebra. A dica do cabeçalho ordenado avisa "(dentro de cada grupo)".

## [5.185.0] — 2026-10-19

### Correções

- **Relatórios:** relatório sem paginação sobre uma tabela grande (dezenas de milhares de linhas) derrubava a tela com erro no servidor. Agora ele carrega usando bem menos memória e, quando o resultado não cabe, mostra "Este relatório tem N registros…" pedindo para usar os filtros. Republique o projeto para aplicar.
- **Relatórios:** um botão do cabeçalho numa tela de relatório que não mostra a grade (por exemplo, um "Exportar PDF" que abre outra aba) consultava a tabela inteira a cada clique e podia falhar com erro no servidor. Agora o clique não consulta as linhas.
- **Listagens:** exportar um resultado grande demais para a memória do servidor mostra um aviso pedindo para filtrar, em vez de erro.

## [5.184.1] — 2026-10-19

### Correções

- **Listagens:** em telas de módulo com **Criar pasta** ligado, "Após salvar → Atualizar a linha na listagem" não mostrava a linha nova nem a alteração (o contador do rodapé subia, a linha só aparecia ao recarregar). Republique o projeto para aplicar.
- **Kanban:** em módulo com **Criar pasta** ligado, o cartão salvo por um formulário podia voltar ao quadro sem o título e as ações configurados. Republique o projeto para aplicar.

## [5.184.0] — 2026-10-19

### Novidades

- **Login:** Preferências › Segurança ganha **Login social**. Ligue **Entrar com o Google** e **Entrar com a Microsoft** (contas Microsoft 365) e os botões aparecem na tela de login. Republique o projeto para aplicar.
- **Login:** entra pelo Google ou pela Microsoft só quem já tem usuário ativo com o mesmo e-mail. A verificação em duas etapas, a escolha de unidade, os termos de uso e o horário de acesso continuam valendo.
- **Login:** o login social pode ficar restrito aos domínios de e-mail da empresa (ex.: `suaempresa.com.br`). A tela de Preferências mostra o endereço de retorno para cadastrar no Google Cloud e no Microsoft Entra.

## [5.183.1] — 2026-10-19

### Correções

- **Chat IA:** com o MCP Server publicado, o botão do assistente (e o de Meus Dashboards) sumia para todos os usuários, inclusive o administrador com as consultas liberadas nas permissões do MCP. Agora aparece para quem tem alguma consulta liberada e continua oculto para quem não tem nenhuma. Republique o projeto para aplicar.

## [5.183.0] — 2026-10-18

### Correções

- **Temas:** no grupo Tabelas (DataGrid), o fundo, a cor, o tamanho e o peso do texto do cabeçalho, o fundo das linhas e a cor do texto das células mudavam só a prévia do editor. Agora mudam a listagem do app, em todos os layouts e no tema escuro; sem essas opções no tema, a listagem continua como era.

## [5.182.5] — 2026-10-18

### Correções

- **Segurança:** no Teste Online, um visitante sem login que caía num erro de página pública (site, cadastro, checkout) via a página técnica com o código e os caminhos do servidor. Agora vê a página de erro amigável; quem está logado no app continua vendo o detalhe.
- **Licenças:** uma tela de módulo fora do plano da unidade continuava aberta quando também estava num grupo de permissão próprio, sem módulo. Agora o plano vale para a tela, venha ela de qualquer grupo.
- **App publicado:** atrás de um proxy (nginx, MadCloud), o `TRUSTED_PROXIES` do `.env` era ignorado e todo visitante aparecia com o mesmo endereço, então errar a senha várias vezes trancava o login de todos. Agora o app usa o endereço real de cada visitante.
- **Site público:** com vários clientes enviando o formulário ao mesmo tempo (confirmar pedido, contato), parte dos envios voltava erro e não era gravada. Agora os envios simultâneos esperam a vez e entram todos.
- **Chat IA:** negar as consultas a um perfil (por exemplo, o do portal do cliente) tirava o assistente também do administrador, que pertence a todos os perfis. Agora o que o perfil Admin libera vale para ele.
- **Chat IA:** o botão do assistente aparecia para quem não tem nenhuma consulta liberada, como o cliente do portal, e a conversa só respondia que não havia acesso. Agora o botão não aparece para esses usuários.

## [5.182.0] — 2026-10-17

### Novidades

- **Listagens:** a coluna pode mostrar um campo calculado no Model (accessor), como `field="{nome_formatado}"` ou, de uma tabela relacionada, `field="{cliente->nome_formatado}"`. A listagem abre sem erro; a coluna calculada não ordena nem tem filtro, e a busca procura nas outras colunas.
- **Combos:** o texto das opções pode usar um campo calculado no Model (`display="{nome_formatado}"`) no combo, no rádio, na coluna de combo da lista de itens e no campo de busca. Antes a opção aparecia em branco.
- **Campo de busca:** quando o texto só tem campo calculado, a pesquisa procura nas `search-columns` ou nas colunas de texto do cadastro, em vez de voltar vazia.

## [5.181.1] — 2026-10-17

### Novidades

- **Documentos (PDF):** a `<mad-doc-image>` passa a imprimir arquivos do próprio app em `public/` — `src="images/logo.png"`, `src="/images/logo.png"` ou o caminho completo — e ganha `src="app:logo"`, a logo do sistema (a mesma do cabeçalho e do login). Antes, só a imagem embutida em base64 aparecia; o resto saía como o texto alternativo.
- **Documentos (PDF):** a tabela de dados ganhou a sub-linha: a coluna marcada com `sub-row="true"` sai do cabeçalho e é impressa numa linha de largura total, com fonte menor, logo abaixo de cada registro (o histórico de um lançamento, por exemplo). Registro sem valor não ganha a linha, e a quebra de página não separa o registro da sua sub-linha.

### Correções

- **Permissões:** a tela que entra no grupo de um perfil passa a abrir para quem já está logado no próximo clique, sem sair e entrar de novo. Vale também ao tirar a tela do grupo, ao mudar os perfis de um usuário e depois de salvar a página no Teste Online.
- **PDF:** depois de exportar uma listagem em PDF, o documento seguinte podia sair em outra fonte, com "→", "≥" e "▸" trocados por "?"; e depois de um documento, a listagem em PDF podia mudar de fonte e demorar mais para ser gerada. Cada PDF agora usa sempre a sua própria fonte, não importa o que foi gerado antes.

## [5.178.1] — 2026-10-17

### Correções

- **Gantt:** um cronograma grande com botão de ação no topo (`<mad-gantt-header-action icon>`) deixava o navegador ocupado sem parar depois de abrir, mesmo sem ninguém mexer na tela: o computador esquentava e a tela seguinte às vezes não abria. Agora a tela fica parada depois de carregar.
- **App gerado:** a busca do topo (Ctrl K) e os ícones dos campos de arquivo deixam de redesenhar os ícones da página inteira a cada mudança, o que pesava em telas grandes.

## [5.178.0] — 2026-10-17

### Novidades

- **Listagens:** a grade segue o tema também nas linhas: espessura e cor da linha abaixo do cabeçalho, das linhas entre os registros e de linhas entre as colunas (que passam a existir quando o tema pede). Sem essas opções no tema, a listagem continua como antes em todos os layouts.

## [5.177.1] — 2026-10-17

### Correções

- **Documentos (PDF):** gerar o PDF por um botão ou ação da tela não troca mais o app pelo documento: o PDF abre em outra aba do navegador e o sistema continua na tela de onde foi pedido. Quando o navegador bloqueia a aba nova, aparece o aviso **Documento pronto** com **Abrir documento** e **Baixar**.

## [5.177.0] — 2026-10-17

### Novidades

- **Permissões:** em Administração › Usuários (e em Usuários da unidade), a nova aba "Horário de acesso" define os dias e horários em que cada usuário pode usar o sistema (ex.: seg a sex, 08:00–18:00). Fora deles o login é recusado, a sessão aberta é encerrada e os tokens de API do usuário param de responder.

### Correções

- **Autenticação:** o token do assistente (MCP/Copilot) de um usuário desativado continuava funcionando. Agora ele para de valer assim que o usuário é desativado.

## [5.176.0] — 2026-10-17

### Novidades

- **Lista de itens:** nova coluna `type="spinner"` no `<mad-field-list-column>`: campo numérico com botões − e +, que respeita `min`, `max` e `step`. Funciona com soma no rodapé e com on-change, inclusive nas linhas adicionadas.

## [5.175.1] — 2026-10-17

### Correções

- **App gerado:** imprimir uma tela pelo navegador (Ctrl P) trazia o topo do app desmontado e o menu lateral antes do conteúdo. Agora sai só a tela, na largura toda e sem os botões de ação; o cupom do PDV continua saindo sozinho.
- **Calendário:** na visão Mês, os números dos dias do mês anterior e do seguinte ficavam claros demais para ler, principalmente no tema escuro. Agora ficam legíveis e continuam mais suaves que os dias do mês.

## [5.175.0] — 2026-10-17

### Melhorias

- **App gerado:** um manifest ou ícone declarado no Header Tags do projeto passa a valer no lugar dos do framework, e o app pode ser instalado com nome e ícone próprios. Projetos sem essas tags não mudam.

### Correções

- **App gerado:** imprimir qualquer tela pelo navegador (Ctrl P) saía com as páginas em branco. Agora a tela sai impressa normalmente, e o PDV continua imprimindo só o cupom.
- **Tema ERP:** o texto "Buscar em tudo... (Ctrl K)" da barra do topo ficava claro demais para ler no modo claro.
- **Menu:** o número do contador ao lado de um item do menu ficava difícil de ler em temas com vermelho claro, comum no modo escuro.

## [5.174.0] — 2026-10-17

### Novidades

- **Listagens:** nova tag `<mad-row-expand target="PedidoList" :params="['cliente_id' => '{id}']" />` dentro do `<mad-grid>`: uma seta em cada linha abre, logo abaixo dela, outra tela filtrada pelo registro, como os pedidos do cliente, sem o título e os filtros dessa tela.
- **Listagens:** fica uma linha aberta por vez, e a seta fecha. A linha continua aberta depois de ordenar, atualizar ou salvar. Na visão em Cards, a tela abre na cortina lateral, com o título (o `label`, ou o da própria tela) e o X para fechar.
- **Formulário:** o "Novo" de uma listagem aberta dentro da linha ou do `<mad-transporter>` já vem com o registro pai escolhido (o cliente da linha, no pedido novo). O que a tela preenche ao abrir continua valendo, e a edição de registro não muda.
- **Listagens:** no `:params` do `<mad-row-expand>`, `{coluna}` vem da linha e o resto vai como está; o objeto `{'cliente_id': '{id}'}` também é aceito, e sem `:params` vai o id da linha. Aceita ainda `forward-params`, `header`, `label`, `icon` e `display-condition`.

### Correções

- **Listagens:** `<mad-nav>` com `:params` no formato `{'campo': '{coluna}'}` derrubava a tela com erro. Agora os parâmetros chegam à tela aberta, com os valores da linha.

## [5.173.2] — 2026-10-16

### Correções

- **Gantt:** o cabeçalho do `<mad-gantt>` (ano, nomes das colunas, a chave dos chips como "Período" e o dia abaixo de cada semana, inclusive na coluna de hoje) aparecia em cinza apagado. Agora fica legível nos temas claro e escuro.

## [5.173.1] — 2026-10-16

### Correções

- **Kanban:** um quadro cuja busca ordenava os cartões (`orderBy` no filtro da busca) não abria em banco PostgreSQL. Agora abre, com os cartões na ordem da busca e a contagem e o total de cada coluna corretos.

## [5.173.0] — 2026-10-16

### Novidades

- **Quadro branco:** `:deletable-notes` limita quem exclui sem limitar os outros gestos. Todos movem, redimensionam, editam e trocam a cor das notas, mas só as notas da lista (as do próprio autor, por exemplo) mostram Excluir, e quem cria uma nota pode excluí-la. Sem o atributo, nada muda.

## [5.172.0] — 2026-10-16

### Novidades

- **Log de requisições:** dá para desligar o log pelo ambiente (`MAD_REQUEST_LOG=0`) ou escolher os tipos registrados (`MAD_REQUEST_LOG_TYPES`). Sem as variáveis, ele continua como antes.
- **Privacidade:** uma tela pode ficar fora do log de requisições com `protected static bool $requestLog = false;`. Nem a abertura nem os envios dela gravam login, IP ou o conteúdo digitado, como numa ouvidoria, num canal de denúncia ou numa conversa 1:1.

## [5.171.0] — 2026-10-16

### Novidades

- **Busca (Ctrl K):** o app pode fazer a busca do topo achar registros, como atividades, clientes ou pedidos, registrando um provedor por tipo (`Mad\Ui\Search\MadSearch::provider()` ou `MAD_SEARCH_PROVIDERS`). Os resultados vêm agrupados por tipo, e o registro escolhido abre na cortina lateral, na janela ou na tela inteira, conforme a tela. Sem provedor, nada muda.
- **Busca (Ctrl K):** os registros chegam depois das telas, sem atrasar a abertura. Se um provedor falhar, só o grupo dele mostra um aviso. Com registros na lista, as telas param em 5 com "Ver as N telas".
- **Busca (Ctrl K):** a lista é navegável pelo teclado e lida pelo leitor de tela (item marcado, grupos com nome, quantos registros vieram). No celular, a lupa fica no botão ⋮ do topo.

## [5.170.2] — 2026-10-16

### Correções

- **Gráficos:** um marcador horizontal acima do maior valor das séries (ex.: "Contratado 11.976 h" com as barras em 4.150 h) não aparecia. Agora o eixo vai até um número redondo acima do marcador, também no eixo da direita.

## [5.170.1] — 2026-10-16

### Correções

- **Listagens:** o destaque por condição (`<mad-row-highlights>`) pintava a linha ou a célula com um fundo tão claro que parecia não ter funcionado; só a barra lateral aparecia. Os tons Perigo, Atenção, Sucesso e Informação agora ficam visíveis no tema claro e no escuro.
- **Formulários:** o destaque das opções dos campos de banco (`<mad-option-highlights>`) recebe o mesmo fundo mais visível.

## [5.170.0] — 2026-10-16

### Novidades

- **Gráficos:** o `<mad-db-chart>` aceita várias séries montadas na tela, em linhas, barras agrupadas ou empilhadas, ou barra com linha no eixo da direita. Serve para curva S (previsto × realizado), horas lançadas × contratado e comparativos.
- **Gráficos:** novos marcadores de linha vertical ("Hoje") e horizontal ("Contratado"), e donut de progresso com a meta marcada no anel e o número no centro (`value`, `goal`, `center`).
- **Gráficos:** nesses gráficos a legenda esconde a série ao clicar, o tooltip mostra todas as séries do ponto, as cores seguem o tema claro ou escuro e o leitor de tela recebe uma descrição em texto. Os gráficos que já existiam não mudam.

## [5.169.0] — 2026-10-16

### Novidades

- **Componentes:** novo `<mad-whiteboard>`, um quadro branco com notas sobre uma grade de pontos. Arraste com mouse ou toque, redimensione pelo canto, edite o texto com duplo clique e troque a cor; cada gesto grava só a nota, sem salvar a tela.
- **Componentes:** o `<mad-whiteboard>` grava as notas num model e tem **Nova nota**, exclusão com confirmação, zoom, quadro travado (só leitura) e notas liberadas por pessoa. Funciona pelo teclado e no celular.

## [5.168.0] — 2026-10-16

### Novidades

- **Componentes:** novo `<mad-week-grid>`, uma escala da semana com pessoas nas linhas e dias nas colunas. Cada clique troca o estado da célula (por exemplo presencial, remoto, ausente) e grava só aquele dia, sem salvar a tela.
- **Componentes:** o `<mad-week-grid>` grava num model (uma linha por semana com as colunas dos dias, ou uma linha por dia) ou chama um método da tela. Também tem navegação de semana, texto livre por linha, feriados destacados, linhas só leitura, **Copiar semana anterior** e total por dia. No celular a semana vira uma lista por dia.

## [5.167.0] — 2026-10-16

### Novidades

- **Componentes:** novo `<mad-heatmap>`, uma matriz de linhas × colunas com a cor da faixa e o número de registros em cada célula, para matriz de risco (probabilidade × impacto), priorização ou competência. Os dados vêm de um model (contagem, soma ou média, com filtros), de uma consulta pronta ou de um array.
- **Componentes:** no `<mad-heatmap>`, `preset="risk"` liga as faixas Baixo, Médio, Alto e Crítico; faixas e cores próprias vão em `:bands`. A célula abre a lista filtrada pelos dois valores (como tela ou cortina lateral) ou chama um método da tela, e mostra os primeiros registros ao passar o mouse. Funciona no tema escuro e no celular.

## [5.166.1] — 2026-10-16

### Novidades

- **Menu:** o app pode mostrar um contador ao lado de um item do menu ("Aprovações 2") e esconder itens ou módulos inteiros por uma regra própria, registrando um provedor (`Mad\Ui\Menu\MadMenu::provider()` ou `MAD_MENU_PROVIDERS`). Vale no menu lateral, no rail, no menu superior, no mega-menu, nos atalhos do topo, no celular e na busca ⌘K; sem provedor, nada muda.
- **Menu:** o contador muda sem recarregar a página, pelo navegador (`Mad.menuBadge()`, `Mad.refreshMenuBadges()`) ou pela resposta da ação (`->menuBadge()`, `->refreshMenuBadges()`); o ícone do módulo mostra a soma das telas dele.

## [5.165.0] — 2026-10-16

### Novidades

- **Lista de itens:** a coluna de combo (`<mad-field-list-column type="dbcombo">`) aceita `:filters`, no formato do combo do formulário, com acesso ao registro aberto — por exemplo `:filters="[['projeto_id', '=', $recordId]]"`. O filtro vale também quando o combo recarrega em cascata e logo depois do Salvar de um registro novo.
- **Listagens:** nova opção `card-below` na listagem: abaixo da largura informada (ex.: `card-below="576"`), a lista abre em Cards, sem passar por cima da escolha que o usuário já fez entre Tabela e Cards.
- **Formulários:** `<mad-cnpj-field>` e `<mad-cep-field>` ganham `fill-mode="empty"`, que preenche só os campos vazios (campo só com espaços conta como vazio) e mantém o que a pessoa já digitou. Sem a opção, a consulta continua sobrescrevendo.
- **Gantt:** a coluna de duração pode contar só dias úteis com `format="working-days"`, pulando fins de semana e feriados do Gantt. Mover uma tarefa sem mudar o prazo de trabalho mantém o número.
- **Dashboards:** gráfico de barras horizontal ganha a opção `first-on-top`, que mostra a primeira categoria no topo (ranking de cima para baixo).
- **Telas com gravação automática:** com o mesmo registro aberto em duas abas ou janelas, uma gravação antiga que chegasse atrasada podia desfazer a mais nova. A chamada com `{ key, seq: true }` em `Mad.call` passa a recusar a gravação mais velha e avisa na aba que perdeu.

### Correções

- **Formulários:** uma data que não existe digitada no campo de data (como 31/02) era gravada como outra data, sem aviso. Agora o Salvar é recusado com "Data inválida." no campo.
- **Formulários:** digitar por cima de uma data já preenchida em `<mad-date-field>` e `<mad-datetime-field>` substitui os dígitos a partir do cursor, em vez de embaralhar a data; letra digitada no campo é ignorada sem mover o cursor.
- **Formulários:** o Salvar não gravava quando o modelo exigia uma coluna que não está na tela e que o banco preenche com valor padrão; a mensagem citava campos que o usuário não tinha como preencher. Agora grava, e quando o campo fora da tela falta de verdade o aviso diz isso.
- **Formulários:** campo obrigatório no banco deixado vazio mostrava um erro técnico com o comando do banco e o caminho do arquivo. Agora aparece a mensagem de campo obrigatório.
- **Formulários:** um campo com o mesmo nome de uma propriedade pública ainda sem valor abria vazio, mesmo com o valor posto pela tela na abertura. Agora mostra o valor do formulário.
- **Formulários:** valor posto pelo código (`$this->form->set()`) em `<mad-radio-field>` fazia a primeira opção do grupo passar a enviar o valor errado ("Sim" gravava vazio); em `<mad-checkbox-field>` e `<mad-switch-field>` não marcava a caixa. Agora marca a opção certa.
- **Formulários:** numa tela com mais de um `<mad-form>`, enviar um deles apagava o que tinha sido digitado e ainda não salvo nos outros quando a ação redesenhava a tela. Agora o que foi digitado continua lá.
- **Formulários:** em `<mad-signature-field>`, a assinatura desenhada vai no envio do formulário mesmo sem clicar em **Confirmar** no quadro; com um modo só, **Editar** uma assinatura já gravada volta a mostrar o quadro.
- **Lista de itens:** caixa de marcar ou chave liga/desliga desmarcada numa linha (`type="checkbox"`/`"toggle"` em `<mad-field-list-column>`) barrava o Salvar com "O campo … é obrigatório"; agora grava desmarcada.
- **Lista de itens:** `:disabled`, `:required` e `:readonly` com expressão em `<mad-field-list-column>` travavam a coluna mesmo quando a expressão valia falso; agora a coluna segue o valor da expressão.
- **Lista de itens:** ao abrir um registro salvo, o `on-change` de coluna podia alterar campos do formulário principal, trocar as linhas ou mostrar avisos; agora, na abertura, ele só carrega as opções e preenche células vazias da própria linha.
- **Listagens:** na edição direto na célula (`edit-mode="inline"`), a data e a data e hora alteradas não eram gravadas, e uma data que não existe (31/02) virava outra data; clicar numa coluna do cabeçalho que fica preso no topo ao rolar não ordenava. Agora gravam, a data inexistente é recusada, e a coluna ordena.
- **Listagens:** a ação do cartão do `<mad-kanban>` e a da linha do `<mad-detail-form>` só rodam no registro em que o botão aparece, e a busca do `<mad-seek>` só seleciona o que ela mostra; no `<mad-detail-form>` o botão passa a seguir a condição (`when-field`, `display-condition`, `disabled-field`) em cada linha.
- **Dashboards:** no `<mad-dashboard-tabs>`, a ação pedida por um painel ao dashboard (`hostWire`) não acontecia, inclusive de dentro de um painel que é outra tela; e o dashboard sem `history`/`prefetch` não abria. Agora as duas coisas funcionam.
- **Dashboards:** com `abbreviate`, os valores do gráfico mantêm a moeda e uma casa decimal (R$10,7K em vez de 11K), igual no eixo e na barra, os rótulos do eixo não se sobrepõem mais e, no celular, o rótulo da maior barra não fica cortado na borda.
- **Gráficos:** `<mad-bar-chart>`, `<mad-pie-chart>` e os demais atalhos por tipo derrubavam a tela quando o título, link ou imagem tinha uma barra (`Vendas/mês`, uma URL). Agora compilam com qualquer conteúdo.
- **Gantt:** quem não pode editar a tela conseguia arrastar a barra, e ela ficava na posição nova mesmo com a mudança recusada. Agora o Gantt abre só para leitura nesse caso, e qualquer arrasto recusado devolve a barra ao lugar.
- **Gantt:** depois de arrastar uma barra, as colunas de início, fim e duração passam a se atualizar na hora.
- **Telas:** abrir pela listagem ou pelo endereço uma ação que responde com aviso, diálogo ou mensagem mostrava um cadastro novo vazio e escondia o aviso. Agora o aviso aparece e a tela de onde se veio continua aberta; um diálogo de confirmação sem a tela por trás não oferece mais um botão que não faz nada.
- **Telas:** o CSS incluído com `@css` mantém o texto entre aspas como foi escrito (por exemplo `content: "a  b"`); antes espaços repetidos e trechos parecidos com comentário eram removidos.
- **Casco do app:** o Voltar do navegador depois de abrir outra tela por um botão trocava só o endereço; agora a tela e o menu acompanham, com ou sem abas internas, também ao voltar para uma tela que não está no menu. Republique o projeto para aplicar.
- **Casco do app:** clicar dentro do painel de um dashboard passa a fechar o sino, as mensagens e outros menus abertos do topo.
- **Temas:** no tema ERP, o item marcado do menu ficava com pouco contraste, principalmente no modo escuro e com marcas laranja ou verde; agora o texto usa um tom da cor da marca que se lê bem nos dois modos, e o X de fechar da aba no modo claro ficou mais visível. Republique o projeto para aplicar.
- **PDV:** em tablets e notebooks, o carrinho da frente de caixa rolava para o lado com itens de nome longo e escondia o total e o remover; agora o nome quebra linha e, quando as colunas não cabem, cada item ocupa duas linhas. O botão **Escolher produto** não passa mais por cima do painel lateral com o menu aberto.
- **Permissões:** quem tem o usuário apagado ou inativado é levado ao login na próxima tela ou ação, em vez de seguir usando o app até a sessão expirar. Republique o projeto para aplicar.
- **Permissões:** apps que já tinham a mesma tela duas vezes em Programas passam a ter uma só ao atualizar, sem mudar o acesso de ninguém; cadastrar a mesma tela de novo é recusado com o aviso "Esta tela já está cadastrada em Programas." no campo da tela. Republique o projeto para aplicar.
- **Permissões:** no celular, as ações de cada programa nos cadastros de grupo, perfil e programa ficavam fora da tela; agora aparecem logo abaixo do nome do programa. Listas de seleção que não cabem na largura passam a mostrar a barra de rolagem lateral. Republique o projeto para aplicar.
- **Documentos (GED):** documento novo sem arquivo deixa de ser gravado; o Salvar pede "Selecione um arquivo.". Republique o projeto para aplicar.
- **E-mail:** `attachment_allowed_mime` ou `attachment_max_bytes` como `null` no `config/mad.php` passam a valer o padrão, em vez de recusar todos os anexos. Republique o projeto para aplicar.
- **App gerado:** o pacote de ícones do app foi atualizado; ícones recentes oferecidos no Studio, como `clock-check`, deixam de sair em branco, e arquivos .ppt/.pptx nos campos de upload voltam a ter ícone. Os ícones já usados continuam iguais. Republique o projeto para aplicar.
- **App gerado:** o administrador de um app novo nasce "Administrador" quando o idioma principal é português ou espanhol (antes vinha "Administrator"). Apps existentes não são renomeados.

### Atenção

- **Lista de itens:** `disabled="false"` ou `disabled="0"` escrito sem dois-pontos em `<mad-field-list-column>` não trava mais a coluna. Para travar, use `disabled` sozinho ou `:disabled` com uma expressão.
- **Lista de itens:** na abertura de um registro salvo, o `on-change` de coluna não altera mais o formulário principal. Se a tela dependia disso para preencher um campo do mestre, faça esse preenchimento na abertura da tela.
- **Formulários:** coluna obrigatória no modelo que o banco preenche com valor padrão deixa de dar erro em `validate()` quando não está na tela; a exigência de campo fora da tela passa a ser feita no Salvar.
- **Permissões:** teste automatizado do app que monta a sessão com um usuário que não existe no banco passa a ser levado ao login (as ações respondem 401). Use um usuário ativo cadastrado.

## [5.164.2] — 2026-10-16

### Correções

- **Listagens:** numa coluna ligada a um campo verdadeiro/falso (como o liga/desliga "Ativo"), as linhas desligadas apareciam em branco, como se nada tivesse sido gravado; o mesmo acontecia na planilha e no CSV exportados. Agora aparecem como `0`, assim como as ligadas aparecem como `1`.

## [5.164.1] — 2026-10-15

### Correções

- **Rotinas:** excluir um registro cuja rotina gerou registros ligados a ele era recusado com "Não é possível excluir este registro: ele está em uso em outra parte do sistema.", e o que a rotina gerou não era desfeito. Agora a rotina desfaz o que gerou e a exclusão segue; se houver registro ligado que a rotina não gerou, a exclusão continua recusada e nada é desfeito.

## [5.164.0] — 2026-10-15

### Novidades

- **Rotinas:** o app passa a executar ações automáticas entre tabelas configuradas na tela de Rotinas: criar, atualizar e acumular registros a partir de um cadastro, refazendo tudo ao salvar e desfazendo ao excluir, com uma mensagem clara quando algo impede a operação.
- **Rotinas:** um botão do formulário ou uma ação da listagem pode executar a rotina com `onRunRoutine`, para lançar de novo, refazer ou desfazer o que ela gerou.
- **Rotinas:** o comando `php artisan mad:routine:install` prepara o banco do app para registrar o que cada rotina gerou.

## [5.163.0] — 2026-10-15

### Novidades

- **Listagens:** nova opção `media-caption` na coluna de imagem (avatar, miniatura, galeria, link de arquivo) define o texto da dica, da legenda da foto ampliada e do link. Aceita texto fixo e campos da linha: `media-caption="Foto de {nome}"`.

### Correções

- **Listagens:** a coluna de imagem gravada no banco mostrava "imagem" ao parar o mouse sobre a foto e como legenda da foto ampliada. Agora fica sem texto, a menos que a coluna defina um.

## [5.162.2] — 2026-10-15

### Correções

- **Documentos (PDF):** imagem colada como data URI com mais de uns 25 KB (a logo do cabeçalho, por exemplo) saía como o texto alternativo em vez da imagem. Valia para qualquer atributo longo de tag `<mad-*>`, inclusive em listagens, kanban, calendário e PDV.

## [5.162.1] — 2026-10-14

### Correções

- **Documentos (PDF):** a ação da listagem ou o botão do formulário que abre um documento (`navigate="MeuDocumento::show({id})"`) mostrava o PDF como texto ilegível dentro da aba do sistema. Agora o documento abre numa aba do navegador, e qualquer arquivo devolvido por uma navegação também.

## [5.162.0] — 2026-10-14

### Novidades

- **Listagens:** nova opção `auto-refresh` no `<mad-grid>`: a listagem se atualiza sozinha a cada N segundos, na mesma página e com os mesmos filtros, e avisa enquanto o servidor não responde.
- **Listagens e Kanban:** quando uma atualização automática traz itens novos, a tela recebe o evento `mad-new-items` com os ids, para tocar um som ou destacar o item.
- **Kanban:** nova opção `card-order-direction` no quadro e em cada etapa fixa (`<mad-kanban-stage>`): `desc` mostra o mais novo no topo da coluna, ao abrir, ao carregar mais, na atualização automática e ao soltar um cartão.
- **Formulários:** campos de imagem, arquivo, avatar, vários arquivos e assinatura ganham a opção `public`: o arquivo enviado passa a ter um endereço fixo, sem login, para usar em páginas do site, e-mail e WhatsApp (`mad_public_url()`). Só aceita imagens (PNG, JPG, GIF, WebP) e PDF, conferidas pelo conteúdo; trocar o arquivo gera um endereço novo, e arquivos já enviados continuam privados.
- **Formulários:** `Mad.call(método, parâmetros, elemento, opções)` aceita `{ background, key }`; com `key`, uma nova chamada de mesma chave substitui a que ainda esperava o servidor.
- **Abas:** `<mad-tabs wrap>` quebra as abas em mais de uma linha em vez de rolar.
- **PDV:** produto montável (`composite-field`) mostra "Monte o seu" na busca e no catálogo no lugar do preço do cadastro, ou o texto de `composite-price-label` (`:price` vira o preço do cadastro).
- **Gantt:** com **Agendamento automático** ligado, arrastar ou esticar uma tarefa empurra as tarefas que dependem dela, respeitando o tipo de dependência e o intervalo, e grava as novas datas.
- **E-mail:** o envio com anexo ganha o modo estrito (`MailService::send(..., strict: true)`), que recusa o e-mail inteiro quando algum anexo é recusado.

### Correções

- **Formulários:** com o app em publicação, um campo que grava ao sair podia voltar ao valor anterior quando a pessoa o alterava duas vezes seguidas; agora a alteração mais nova sempre vence.
- **Formulários:** o primeiro clique em **Salvar** era ignorado quando o campo recém-digitado tinha reação à alteração (`mad:change`); agora a reação roda e o Salvar grava em seguida, uma vez só, mesmo com duplo clique.
- **Formulários:** a ordem escolhida na Lista ordenável (`<mad-sort-list-field>`, `<mad-dbsort-list-field>`) não era gravada ao salvar; agora é gravada separada por vírgula e reaberta na mesma ordem.
- **Formulários:** no Detail Form, grupo de checkbox e busca múltipla do editor da linha não gravavam as marcas nem as mostravam ao **Editar**; agora gravam e reabrem marcadas.
- **Formulários:** os avisos de alteração feita em outra aba e de itens já removidos pediam para atualizar a tela mesmo depois de o Salvar fechar a cortina; agora pedem para abrir o cadastro de novo.
- **Formulários:** a coluna de arquivo da Lista de itens passa a respeitar os **Tipos aceitos** também quando o arquivo é escolhido em "Todos os arquivos" ou solto no campo, e o Salvar confere o tipo.
- **Formulários:** com parte dos itens marcados, a caixa "marcar todos" do Checklist passa a aparecer meio marcada; no tema escuro, caixas marcadas voltam a mostrar o visto.
- **Listagens:** as condições de um botão de ação da linha (exibir quando, desabilitar quando) passam a ser conferidas também ao clicar, e com "Função/expressão" e "Campo" no mesmo botão as duas passam a valer.
- **Listagens:** numa listagem por consulta (`sourceQuery()`), um filtro que não é coluna da consulta deixava a lista vazia ou dava erro, e a busca gerada pelo Studio derrubava a tela; agora o filtro só se aplica sozinho quando a consulta tem a coluna, e a busca funciona.
- **Listagens:** numa listagem por consulta, coluna com `field="{campo}"` saía vazia ou com R$ 0,00 em todas as linhas; agora mostra o valor da consulta.
- **Listagens:** o arquivo exportado da grade (CSV, Excel ou PDF) só pode ser baixado por quem o gerou, enquanto tiver acesso à tela; o link do botão **Baixar** vale 30 minutos.
- **Listagens e painéis:** um campo da barra de filtros dentro de `@if` ou `@can` aparecia para todos os perfis; agora só aparece quando a condição vale, e quem não o vê não consegue filtrar por ele.
- **Listagens e relatórios:** o período padrão (`$defaultPeriod`) não valia na abertura das telas geradas pela plataforma, que abriam com todos os registros; agora abrem no período declarado, já mostrado no chip **Período** e nas datas do seletor, e o período passado no link também é respeitado.
- **Abas:** quando as abas não cabiam na largura, a última visível ficava apagada e as setas de rolagem só apareciam com o mouse em cima; agora a seta fica sempre visível do lado em que há mais abas, e a aba focada pelo teclado rola para a vista.
- **Menu:** tela aberta por endereço, favorito ou por botão que leva a outro módulo marcava o primeiro módulo no menu lateral e na trilha do topo; agora o menu acompanha o módulo da tela, inclusive de telas que não estão no menu.
- **App gerado:** a faixa do topo dava um pequeno pulo depois de cada tela abrir, empurrando a busca e os ícones de aviso; agora o topo já chega pronto.
- **App gerado:** a tecla Esc não fechava o painel de notificações, o de mensagens nem o menu Exportar da listagem; agora fecha e o foco volta ao botão que abriu.
- **App gerado:** navegando pelo teclado (Tab) não dava para ver qual campo, caixa, opção, botão (inclusive os da listagem), aba, seletor ou item do menu estava focado; agora o foco mostra um contorno nos temas claro e escuro, e com o mouse nada muda.
- **App gerado:** o "×" de limpar do seletor, o "/" da trilha do topo e o contorno de foco do menu superior ficavam claros demais para ler; agora passam do contraste mínimo nos temas claro e escuro.
- **Temas:** o tema do app forçava uma margem em todo botão de opção e caixa de seleção da página, inclusive em HTML próprio da tela; agora o CSS do projeto ajusta essa margem sem precisar de `!important`.
- **Temas:** o CSS incluído com `@css` volta a aplicar regras com `:is(`, `:not(`, `:hover`, `::before` e larguras com `calc()`, que deixavam de valer na tela.
- **PDV:** o marcador de produto montável (`composite-field`) pode ser calculado no filtro do caixa (`:where`); antes a tela inteira virava "configuração incompleta". E a pizza escolhida pela busca e confirmada no montador volta a entrar no carrinho.
- **PDV:** o `<mad-pdv>` colocado dentro de uma tela comum não buscava produto, não chamava o montador da tela (`on-compose`) e não fechava a venda; agora funciona como na página de PDV.
- **PDV:** com o caixa aberto em mais de uma aba, a busca e a finalização às vezes falhavam até recarregar a tela; agora o caixa se recupera sozinho.
- **PDV:** no celular, o carrinho rolava para o lado e escondia o total, o remover e a descrição do item montado; agora cada linha quebra em duas e cabe na tela.
- **Organograma:** com filtro escrito como função (`:where`), os registros escondidos voltavam a aparecer ao expandir ou mover um nó; agora o filtro vale em todas as ações.
- **Permissões:** botão `<mad-btn navigate>` que abre uma listagem ou dashboard não sai mais bloqueado com "Sem permissão para incluir"; sem acesso à tela, a dica passa a ser "Sem acesso a esta tela".
- **Permissões:** clonar um grupo passa a copiar também as ações liberadas em cada programa; antes o grupo novo saía com acesso completo a todos eles.
- **Permissões:** atualizar uma instalação existente e rodar os dados de referência não deixa mais a mesma tela duas vezes em **Programas**.
- **Site:** links de página pública com token (convite, avaliação) que tinham letra maiúscula ou `_` respondiam "não encontrado"; agora abrem a página.
- **Site:** o token de um link de página pública não aparece mais no log de requisições nem na telemetria, e as páginas do site deixam de enviar o próprio endereço a outros sites.
- **Site:** script próprio da página que trata links de seção (`href="#…"`) volta a funcionar, com rolagem suave e sem encher o histórico do Voltar.
- **Documentos (GED):** arquivo maior que o limite de envio do servidor não grava mais o documento sem o arquivo; o Salvar avisa e não grava.
- **Banco de dados:** em tabelas com colunas de auditoria, a data de alteração passa a ser preenchida já na criação do registro e também quando o código altera várias linhas de uma vez pelo model.
- **E-mail:** convite de calendário em `.ics` passa a sair anexado, e anexo recusado (tipo não aceito, acima do limite ou inexistente) deixa de sumir calado: aparece no log de e-mail de **Preferências › E-mail**.
- **Webhooks:** `mad:webhook test` e `mad:webhook secret` com uma unidade inexistente ou inativa passam a avisar "Unidade N não existe ou está inativa." sem criar um endereço sem uso.

### Atenção

- **Listagens:** um botão de ação da linha com "Função/expressão" e "Campo" no mesmo botão passa a obedecer às duas condições (antes a primeira era ignorada), e o servidor recusa a ação numa linha que a condição esconde ou desabilita. Confira as telas que usam as duas: um botão que hoje aparece pode sumir.
- **Formulários:** os endereços públicos dos arquivos enviados com `public` dependem da chave do app (`APP_KEY`). Se trocar a chave, defina `MAD_UPLOAD_PUBLIC_KEY` com a chave antiga, ou os endereços já distribuídos deixam de abrir.
- **Permissões:** `<mad-btn :navigate="'Tela::método'">` passa a conferir a permissão do método nomeado (antes conferia sempre a de incluir). Um perfil sem essa ação passa a ver o botão desabilitado.
- **Apps publicados:** as correções desta versão estão no runtime do app. Republique o projeto para aplicar.

## [5.161.1] — 2026-10-14

### Correções

- **Formulários:** o destaque das opções de DB Combo, DB Select, DB Unique Search e DB Multi Search não pintava nada quando a coluna da regra era de tamanho fixo (CHAR) no PostgreSQL, como uma `uf` com "PB". Republique o projeto para aplicar.
- **Listagens:** o mesmo valia para o destaque da linha e para as condições de exibir ou desabilitar uma ação da grade: com coluna de tamanho fixo no PostgreSQL, a regra nunca casava. Republique o projeto para aplicar.

## [5.161.0] — 2026-10-13

### Novidades

- **Webhooks recebidos:** o app passa a receber avisos de outros sistemas (pagamento, ponto, loja, transportadora) em `/api/webhooks/<nome>`, sem escrever rota nem conferência de assinatura. O que existe é definido no projeto; cada aviso é conferido, guardado e entregue ao código do projeto. Republique o projeto para aplicar.
- **Webhooks recebidos:** o remetente recebe a resposta na hora e o processamento acontece depois, com fila quando há uma rodando e sem depender dela quando não há. Aviso repetido pelo remetente não é processado duas vezes, e o que falha é tentado de novo sozinho, com intervalo crescente.
- **Webhooks recebidos:** conferência por assinatura (como GitHub, Stripe e Shopify enviam), por token no cabeçalho ou no endereço, ou por lista de endereços liberados. Sem segredo definido, nenhum aviso é aceito.
- **Webhooks recebidos:** webhook por unidade. Cada unidade tem o próprio endereço e o próprio segredo, e o código do projeto roda já na empresa e na unidade donas do aviso.
- **Administração:** nova tela **Webhooks recebidos**, com o endereço para copiar, gerar ou colar o segredo (mostrado uma única vez), pausar e retomar. O segredo anterior continua aceito durante a troca, para nenhum aviso se perder.
- **Administração:** nova tela **Entregas**, com tudo o que chegou, a situação de cada aviso, o motivo quando falhou ou foi recusado, o conteúdo recebido e o botão **Reprocessar** para o que falhou.
- **Linha de comando:** `php artisan mad:webhook list`, `mad:webhook secret <nome>` e `mad:webhook test <nome>` (envia um aviso de teste assinado para o próprio app) ajudam a configurar e conferir sem depender do remetente.

### Atenção

- **Webhooks recebidos:** o recurso cria duas tabelas novas. Em app já publicado, rode as migrations (o deploy do MadBuilder já faz isso); até lá o endereço responde "tente mais tarde" e nada é perdido do lado do remetente que repete o envio.
- **Agendador:** a repetição automática de avisos que falharam e a limpeza do histórico rodam pelo agendador do app, a cada minuto. Sem agendador, a repetição acontece quando o próximo aviso chega.

## [5.160.0] — 2026-10-13

### Novidades

- **Kanban:** as etapas do quadro podem ser declaradas na própria tela, com `<mad-kanban-stage value="novo" label="Novo" color="#3B82F6" />` dentro do `<mad-kanban>`, sem tabela de etapas. Para usar outra coluna da tabela de etapas como chave, há o `stage-key-field`.
- **Kanban:** o quadro pode se atualizar sozinho com `auto-refresh="15"` (segundos). Enquanto o servidor não responde, um aviso com contagem e o botão "Tentar agora" fica na tela até a atualização voltar.
- **Kanban:** ao arrastar um cartão para perto da borda, o quadro rola sozinho até a coluna que está fora da tela, e a coluna longa rola até o fim. Para desligar, use `drag-autoscroll="false"`.
- **PDV:** item composto. Com `composite-field` e `on-compose` no `<mad-pdv>`, o produto marcado abre o montador da sua tela (pizza meio a meio, borda, adicionais) e entra no carrinho com o preço e a descrição calculados no servidor; a venda grava também as linhas filhas. `item-description-field` guarda a descrição montada. Republique o projeto para aplicar.
- **Listagens:** a listagem pode ler de uma consulta em vez de uma tabela só, por exemplo para juntar duas tabelas na mesma lista. Página, ordenação, busca, filtros, total do rodapé e exportação funcionam sobre o resultado. Declare `sourceQuery()` na tela.
- **Dashboards:** o painel e a listagem podem abrir já num período escolhido, como hoje ou os últimos 7 dias; o filtro mostra esse período e o Limpar volta para ele. Declare `$defaultPeriod` na tela.
- **Formulários:** novo `<mad-hidden-field name="…" value="…" />`, um campo que não aparece na tela e é gravado com os demais. Serve para valor fixo ou calculado pela tela.
- **Formulários:** `$this->form->date('campo')` devolve a data do campo pronta para usar, venha ela como o usuário digitou ou no formato do banco. `MadForm::parseDate($valor)` faz a mesma leitura para um valor avulso.
- **Formulários:** um `<mad-field-list>` com `model` e `foreign-key` dentro do `<mad-detail-fields>` passa a ser a lista de itens da linha do detalhe (detalhe do detalhe). Ela abre com os itens da linha em edição e é gravada junto com a linha no Salvar.
- **Lista de itens:** em `<mad-field-list-column type="dbcombo">`, `depends-on="@campo"` faz o combo da linha depender de um campo do formulário principal. Trocar o campo recarrega o combo de todas as linhas.
- **Permissões:** o perfil ganhou o campo Página Inicial. Quem tem o perfil e não escolheu a própria entra por essa tela, em vez da primeira do menu. Republique o projeto para aplicar.
- **Site público:** em Preferências › Site dá para escolher a empresa em que nasce a unidade de quem se cadastra pelo site e a primeira tela que essa pessoa vê. Em branco, tudo continua como antes. Republique o projeto para aplicar.
- **Site público:** o cadastro pelo site dispara o evento `SiteSignupCompleted`. Um listener do projeto cria os dados da conta nova (a loja, um cadastro modelo) no mesmo momento, já dentro da unidade recém-criada.
- **Site público:** `site_url('/caminho', absolute: true)` devolve o endereço completo, com domínio, para link enviado por e-mail ou WhatsApp e para QR Code.
- **Telas:** `_stateExcludedProps()` lista as propriedades públicas que só servem para desenhar a tela (a lista que a view percorre). Elas deixam de ir e voltar a cada clique; recarregue-as no `hydrate()`.
- **Multi-unidade:** opção para a leitura não devolver nada quando não há unidade definida (`MAD_UNIT_SCOPE_EMPTY=closed`). Protege a página pública que esquece de escolher a unidade: em vez de mostrar os registros de todas, mostra nenhum. Vem desligada.

### Melhorias

- **Listagens:** ao excluir um registro que outros usam, o aviso passa a dizer onde ele está em uso e quantos registros são (por exemplo, "em uso em Produtos (3 registros)"), no lugar de "em uso em outra parte do sistema".
- **Site público:** página do site sem ação pública ficou mais leve: o estado da tela não vai mais no HTML. Numa vitrine com 180 produtos, a página caiu de 98 KB para 49 KB.
- **App gerado:** abrir uma tela faz três pedidos a menos ao servidor: a busca, as notificações e as mensagens do topo chegam junto com a página. Em hospedagem que atende um pedido por vez, a tela aparece em cerca de metade do tempo. Republique o projeto para aplicar.
- **Temas:** a cor da dica de campo (`hint=`) agora pode ser trocada pelo projeto: defina `--mad-hint-color` no CSS do projeto (vale no tema claro e no escuro, sem `!important`).

### Correções

- **App gerado:** durante uma publicação, a tela mostra "Atualizando o sistema" e repete a ação sozinha quando o app volta, em vez de abrir a janela técnica de erro para quem está usando.
- **App gerado:** os diálogos de `MadMessage` (confirmação, pergunta, aviso e erro) juntavam o texto num parágrafo só. Agora cada quebra de linha do texto aparece no diálogo.
- **App gerado:** o console do navegador não registra mais "Erro de rede" ao recarregar uma tela que se atualiza sozinha, nem "FullCalendar is not defined" em telas sem calendário com a rede lenta.
- **Kanban:** um quadro que ficou aberto durante uma publicação respondia erro a cada atualização e a cada cartão arrastado, até a página ser recarregada. Agora ele se recompõe sozinho.
- **Kanban:** a atualização do quadro não devolve mais a coluna ao topo nem esconde os cartões que já tinham sido carregados pela rolagem. O cartão que estava à vista continua no mesmo lugar.
- **Listagens:** em listagem com muitas colunas, o valor aparecia quebrado ("R$" numa linha e "6,00" na de baixo) e a última coluna ficava cortada sem barra de rolagem. Valores, números e datas agora ficam numa linha só e a barra horizontal aparece quando a listagem não cabe na tela.
- **Listagens:** depois de uma ação que atualiza só a linha, os botões daquela linha ficavam sem o atributo `title`, e automações que procuram o botão pela dica deixavam de achá-lo.
- **Dashboards:** cartão de indicador estreito cortava o rótulo ("VEN…") quando havia selo de variação. Agora o selo desce para a linha de baixo quando os dois não cabem lado a lado.
- **Dashboards:** no filtro em estilo chips, o × do período por datas não limpava o período.
- **Formulários:** a mensagem de erro que a própria tela mostra num campo (`fieldError()`) ficava na tela depois de o usuário corrigir e a ação gravar. Agora ela sai quando a mesma ação passa.
- **Formulários:** em `<mad-detail-form>`, a linha nova ignorava o valor padrão dos campos (`value`, `:checked`) e gravava vazio. Agora abre com o padrão de cada campo.
- **Formulários:** o `<mad-datetime-field>` trocava dia e mês na tela depois de qualquer ação quando o dia era até 12 (`05/10/2026 19:45` virava `10/05/2026 19:45`), e o Salvar seguinte gravava a data trocada.
- **Lista de itens:** em `<mad-field-list>`, o valor que o `on-change` de uma coluna colocava em outra coluna de combo (`$this->form->set('coluna[]', …)`) aparecia na tela e era enviado vazio no Salvar. Agora vai o valor que está na tela.
- **Botões:** `mad:click` com texto vindo do Blade (`mad:click="onStatus('{{ $status }}')"`) num `<mad-btn>` deixava a tela com erro. Agora o texto chega ao método.
- **Botões:** o `<mad-btn>` com `href` e `disabled-when` continuava clicável quando a condição mandava desabilitar. Agora fica desabilitado como os demais botões.
- **Permissões:** o aviso de ação recusada mostrava o nome interno do método ("Sem permissão para salao cancelar comanda"). Agora mostra o nome dado em `#[MadPermission('…')]`, o mesmo da tela de Perfis, também na dica do botão desabilitado.
- **PDV:** num `<mad-pdv>` com `:where` em closure, depois de Finalizar o carrinho não limpava, a busca e o Escolher produto voltavam vazios e o filtro deixava de valer nas buscas. Closure que usa `$this` da tela dava erro ao abrir. Republique o projeto para aplicar.
- **PDV:** o botão de remover item de cada linha do carrinho aparecia sem o ícone.
- **Organograma:** `<mad-org-chart>` com `:where` em closure deixava de receber as respostas do servidor depois da primeira ação.
- **Documentos (PDF):** linhas preparadas no gancho do documento (`$record->setRelation('itens', …)`) não apareciam no repetidor nem na tabela, que saíam vazios. Agora o bloco cujo detalhe tem o nome dessa lista a imprime, com totais.
- **Site público:** link `href="#secao"` numa página do site abria a página inicial e perdia o endereço e os parâmetros. Agora rola até a seção da própria página.
- **Site público:** `site_url()` chamado em comando, tarefa agendada ou job de fila devolvia um caminho de pasta do servidor no lugar do endereço. Agora parte do endereço configurado do app.
- **Avisos:** no celular, depois de um aviso (`->toast()`), o primeiro toque na tela não pegava, e em telas de 360 px o aviso passava da borda. Agora só o cartão do aviso recebe o toque e ele cabe na tela.
- **Temas:** dentro do app, caixa de seleção e opção (radio) escritas em HTML próprio, sem classe `mad-*`, apareciam vazias mesmo marcadas. Agora mostram a marca, no tema claro e no escuro.
- **Menus:** o rótulo de grupo do `<mad-dropdown>` (`<mad-dropdown-label>`) e textos com a classe `mad-hint` saíam em cinza claro demais para ler. Passam a usar o mesmo tom da dica de campo, nos dois temas.

### Atenção

- **Formulários:** em `<mad-detail-form>`, o `<mad-switch-field>` desligado passa a gravar `0` (ou o `value-off` da tag), onde antes ficava vazio. É o que o formulário principal e a lista de itens já gravam. Código que testava "vazio" para saber se estava desligado deve aceitar `0`.
- **Formulários:** quem já tinha um `<mad-field-list>` com `model` e `foreign-key` dentro de `<mad-detail-fields>` via os itens ligados ao registro da tela. Agora eles são ligados à linha do detalhe: confira se a `foreign-key` da lista aponta para a tabela do detalhe.
- **Telas:** propriedade da tela preenchida com uma data no formato do banco e ligada a um campo de data de mesmo nome voltava como texto (`11/10/2026`) depois de qualquer ação, e a consulta seguinte não achava nada. Agora ela continua no formato do banco (`2026-10-11`). Tela que lia essa propriedade como `dd/mm/aaaa` deve usar `$this->form->date('campo')` ou `$this->form->get('campo')`.
- **Dashboards:** gráfico de números inteiros sem `format` deixa de mostrar casas decimais ("PDV: 1,00" vira "PDV: 1", e a soma de uma coluna inteira passa de "19,00" para "19"); o eixo anda de 1 em 1. Para manter as casas, use `format="numeric:2"`. Gráficos de valores e os que já têm `format` não mudam.
- **Dashboards:** faixa de indicadores e linhas de gráficos colocadas uma embaixo da outra ganham 16 px de espaço entre si (antes ficavam coladas). Duas `<mad-form-grid>` soltas, uma embaixo da outra, direto no corpo da página, ganham o mesmo espaço.

## [5.159.1] — 2026-10-13

### Melhorias

- **Listagens:** a tecla Esc fecha o painel do filtro do cabeçalho e devolve o foco ao botão que o abriu.
- **Menu do sistema:** o título do painel de notificações e de mensagens ficou mais legível, no tema claro e no escuro.

### Correções

- **Listagens:** no celular, o painel de um filtro do cabeçalho abria cortado para fora da tela e o botão de aplicar ficava inalcançável. Agora o painel abre para o lado em que cabe.
- **Menu do sistema:** no celular, as notificações, as mensagens, os temas e o menu do perfil abriam cortados dentro do painel do topo; o menu do perfil quase não aparecia. Agora abrem inteiros, dentro da tela.
- **Componentes:** lista do combo com opção de texto comprido, calendário, seletor de ícone e a dica dos indicadores saíam da tela quando o campo ficava perto da borda direita. Agora ficam dentro dela, e abrem para cima quando não há espaço embaixo.
- **Componentes:** o menu do `<mad-dropdown>` dentro de um bloco com rolagem aparecia cortado. Agora aparece inteiro.

## [5.159.0] — 2026-10-13

### Novidades

- **Campos de seleção:** as opções de um campo de banco podem ganhar cor e selo conforme os dados do registro, com `<mad-option-highlights>` dentro de `<mad-dbcombo-field>`, `<mad-dbselect-field>`, `<mad-dbunique-search-field>` e `<mad-dbmulti-search-field>`. Serve para sinalizar na própria lista o cliente inativo, o produto sem estoque ou o título vencido. A condição é a mesma do destaque da linha da grade. Sem a tag, o campo continua igual. Republique o projeto para aplicar.

## [5.158.1] — 2026-10-13

### Melhorias

- **Componentes:** a tecla Esc fecha o menu do `<mad-dropdown>`.

### Correções

- **Site público:** o cadastro recusava quem enviava em poucos segundos (preenchimento automático, gerenciador de senhas) só com "Confira os dados e envie de novo.", e reenviar na hora era recusado de novo. Agora o aviso diz que o envio foi rápido demais, os dados ficam e o reenvio passa.
- **Site público:** o formulário de contato enviado em poucos segundos mostrava "Mensagem recebida" sem guardar o contato. Agora ele volta com o aviso e os dados, e o reenvio é guardado.
- **Componentes:** no celular, o menu do `<mad-dropdown>` abria cortado para fora da tela quando o botão ficava perto da borda. Agora ele abre para o lado em que cabe, e para cima quando não há espaço embaixo.
- **Licenciamento:** com a licença da unidade vencida ou inativa, o administrador do sistema via a faixa do topo dizer que era a licença, mas a tela bloqueada dizia só "Você não tem acesso a esta tela". Agora a tela bloqueada repete o aviso da licença e o botão "Editar a licença".

## [5.158.0] — 2026-10-13

### Novidades

- **Licenciamento:** em Cobrança, o dono do sistema informa um e-mail e um WhatsApp de suporte, mostrados ao administrador da unidade quando a licença vence e a cobrança está desligada.

### Melhorias

- **Site público:** a cor do aviso de erro dos formulários do site passa a ser a variável `--site-danger`, para sites de fundo escuro poderem clarear o vermelho.
- **Formulários:** o subtítulo das seções ficou mais legível nos temas claro e escuro.

### Correções

- **Site público:** a página de cadastro aberta pelo "Criar conta" do menu ou do rodapé pedia "Escolha um plano." sem mostrar nenhum plano. Agora ela lista os planos com preço e teste grátis, com o primeiro já marcado; com um plano só ele é assumido, e sem plano disponível a página aponta o contato.
- **Site público:** plano sem preço anual não pode mais ser contratado no período anual pelo cadastro do site.
- **Licenciamento:** com a licença vencida ou inativa, a tela só dizia "Você não tem acesso a esta tela". Agora a faixa do topo, a tela bloqueada e o aviso de quem abre uma tela em cortina lateral dizem que é a licença, a data e o que fazer: renovar a assinatura, falar com o suporte ou com o administrador da unidade.
- **Formulários:** em campos de imagem sem "Tamanho máximo" ou "Tipos aceitos" configurados, um arquivo acima de 5 MB ou de tipo não aceito era avisado no campo, mas o Salvar gravava o resto e dizia "Registro salvo". Agora o Salvar é recusado com a mensagem no campo, também em telas com código próprio e em cortina lateral. Republique o projeto para aplicar.
- **Temas:** no tema escuro, a caixa de enviar imagem ficava branca com o texto quase invisível, e a aba selecionada, o "clique para enviar" e o aviso "Nenhum item adicionado" tinham pouco contraste. O campo de assinatura também passa a seguir o tema. Republique o projeto para aplicar.
- **Temas:** no tema escuro, botões que são links (como "Ir para o início" da tela bloqueada) apareciam sem texto.

## [5.157.1] — 2026-10-13

### Atenção

- **Permissões:** com a licença vencida ou inativa, só as telas de renovação continuam abertas, para o administrador da unidade. Antes, telas dadas direto no perfil ou por perfil global seguiam abertas. Unidade sem contrato não muda.

### Correções

- **Componentes:** o menu suspenso escrito com `label` e `icon` (`<mad-dropdown label="Exportar" icon="download">`) saía sem botão e não abria, e o item com `label` saía sem texto. Agora os dois aparecem.

## [5.157.0] — 2026-10-13

### Atenção

- **Campos:** o campo de moeda (`<mad-money-field>`) e a coluna de moeda da lista de itens agora digitam como o campo numérico: digitar "10" grava 10,00 e a vírgula separa os centavos. Antes "10" virava 0,10. Para manter o modo calculadora, use `fill-direction="right"`. Republique o projeto para aplicar.
- **Permissões:** em unidade com plano, o perfil dado na aba Perfis do usuário passa a respeitar o plano: telas de módulos que o plano não inclui somem do menu e ficam bloqueadas. Para liberar, inclua o módulo no plano ou na licença da unidade. Unidade sem plano não muda.
- **Permissões:** o vínculo de uma pessoa com uma unidade precisa ter ao menos um perfil (ou "Administrador da unidade"). Vínculos já gravados sem perfil passam a ser cobrados no próximo Salvar do usuário.

### Melhorias

- **Permissões:** o campo Página Inicial do usuário lista as telas do menu pelo título que o menu mostra, em vez do nome técnico de todas as telas do sistema.
- **Listagens:** o botão de uma ação da linha mostra que está carregando enquanto a ação roda. Antes, uma ação que pedia confirmação levava alguns segundos para abrir o "Tem certeza?" sem nenhum sinal na tela.

### Correções

- **Usuários:** usuário cadastrado com Unidade Principal e perfil agora entra no sistema; antes ficava preso no login com "Unidade é obrigatória". Quem ainda não tem unidade liberada vê o que falta e a quem pedir. O usuário novo nasce com "Ativo" ligado.
- **Usuários:** a dica do campo de perfis aparecia com `&quot;` na tela, e a lista de perfis por unidade escondia perfis sem barra de rolagem. Agora o texto sai certo e todos os perfis aparecem.
- **Permissões:** botão que abre uma tela em cortina ou janela sem permissão para ela agora mostra "Você não tem acesso a esta tela". Antes o clique não fazia nada.
- **App gerado:** abrir o endereço `/app/` mostrava "Forbidden" em inglês; agora leva quem já entrou para a sua tela inicial e quem não entrou para o login.
- **Site:** no cadastro e no contato do site, o formulário recusado agora mostra a mensagem de cada campo, mantém os dados digitados e os termos marcados. Antes voltava sem nenhum aviso.
- **Site:** errar a senha ou o e-mail no cadastro do site não bloqueia mais a pessoa por 10 minutos; quando o limite de tentativas é atingido, o formulário diz em português quanto tempo esperar.
- **Planos:** com a cobrança desligada, plano novo não aparece mais sozinho na vitrine do site como "Sob consulta" com o botão "Assinar". Plano sem preço e sem teste grátis mostra "Falar com vendas".
- **Campos:** campo numérico e de moeda gravavam outro valor quando se digitava logo depois de clicar ou de limpar (ex.: "12" virava 812 ou 2); agora gravam exatamente o que foi digitado.
- **Campos:** arquivo acima do limite ou de tipo não aceito deixa o aviso embaixo do campo e o Salvar é recusado com essa mensagem. Antes o aviso sumia em segundos e a tela dizia "salvo" com o arquivo antigo.
- **Campos:** `readonly` no combo e no select agora trava o campo, também pelo teclado. Antes a lista abria e o valor podia ser trocado.
- **Formulários:** campo do formulário com o mesmo nome de uma propriedade da tela agora chega à tela ao Buscar ou Salvar. Antes o valor digitado sumia.
- **Formulários:** no sub-formulário em modal, cortina ou na linha, "Adicionar" com campo obrigatório vazio não põe mais uma linha em branco: o campo mostra "O campo X é obrigatório." até ser preenchido.
- **Formulários:** quando uma linha da lista não pode ser gravada, o aviso diz a lista, a linha e a coluna ("Na lista Tamanhos, linha 2: O campo Tamanho é obrigatório."). Antes citava o campo do formulário com o mesmo nome.
- **Formulários:** coluna da lista escondida por condição não desalinha mais as colunas seguintes.
- **Formulários:** no celular, cada campo da lista de itens ocupa a largura do cartão, em vez de ficar estreito e centralizado; e `:removable="false"` (ou `addable`/`sortable` falsos) agora desliga de fato o botão correspondente.
- **Listagens:** com uma quantidade por página fora das opções padrão (por exemplo 30), o seletor "Por página" mostrava 10; agora mostra o valor usado. Listagem sem paginação mostra "1–5 de 5" em vez de "1–0 de 5".
- **Listagens:** filtro liga/desliga desligado não aparece mais como filtro ativo ("…: 0" e "1 filtro"); ligado, mostra "Sim".
- **Tema:** no modo escuro, os avisos de informação, sucesso, atenção e erro ficavam com o texto quase invisível, e a mensagem de erro embaixo do campo saía cinza. Agora são legíveis.
- **Tema:** selos coloridos, avisos flutuantes, dicas dos campos, a trilha do topo e os títulos das colunas da listagem ficaram mais legíveis nos temas claro e escuro.

## [5.156.0] — 2026-10-11

### Correções

- **Formulários:** na lista de itens, o valor gravado num combo podia aparecer trocado ou em branco ao abrir o registro ou ao recarregar as linhas: a ficha com "Fermento 20 g" abria como "20 kg", e o campo obrigatório em branco barrava o Salvar. Agora a tela mostra o que foi salvo. Republique o projeto para aplicar.

## [5.155.0] — 2026-10-11

### Novidades

- **Site:** a página do site pode tirar o nome do site do fim do título da aba, com `$this->pageSeo['title_suffix'] = false` no `mount()`. Serve para a vitrine de cada loja de um marketplace mostrar só a marca da loja. Sem a opção, o título continua igual. Republique o projeto para aplicar.

## [5.154.0] — 2026-10-11

### Novidades

- **Listagens:** o separador do arquivo CSV exportado pode ser escolhido: ponto e vírgula (padrão), vírgula, barra vertical, tabulação ou outro caractere, com `csv-delimiter` no `<mad-grid>`. Sem a opção, o arquivo continua igual. Republique o projeto para aplicar.

## [5.153.0] — 2026-10-10

### Novidades

- **Copilot IA:** fichas, listas e tabelas de registros mostradas pelo chat ganham o botão "Abrir no sistema", que leva à tela de edição do registro. O botão só aparece para as telas que a pessoa pode editar. Republique o projeto para aplicar.

### Correções

- **Copilot IA:** os filtros e a busca do painel montado pelo chat mostravam "Atualizando…" e o painel continuava igual. Agora o painel é atualizado; quando os dados vêm de consulta ao banco, na hora e sem nova resposta da IA. Republique o projeto para aplicar.
- **Copilot IA:** ao reabrir uma conversa, o painel aparecia repetido, com os gráficos soltos e as versões anteriores do filtro.

## [5.152.0] — 2026-10-10

### Novidades

- **Copilot IA:** no cartão de confirmação de uma alteração, a pessoa pode corrigir valores como quantidade, data, situação ou observação antes de confirmar. O registro que vai ser alterado nunca fica editável.

### Correções

- **Copilot IA:** a confirmação de uma alteração grava exatamente o que o cartão mostrou. Um valor que não estava no cartão é ignorado. Republique o projeto para aplicar.

## [5.151.1] — 2026-10-10

### Novidades

- **Segurança:** quando a verificação em duas etapas de uma conta é bloqueada por códigos errados, o dono recebe um e-mail na hora (um por bloqueio), com a data, o endereço de origem e a orientação de trocar a senha. O modelo do e-mail fica em **Preferências › E-mail › Bloqueio do 2FA**; sem modelo próprio, sai no idioma da conta.
- **Usuários:** nova ação **Liberar verificação em duas etapas** na lista de usuários, para o administrador desbloquear a conta antes do prazo de 15 minutos.
- **Formulários:** a cortina lateral e o modal podem pedir confirmação antes de fechar com Esc, no X ou no clique fora quando há alteração não salva. Ligue com `protected static bool $confirmDiscard = true;` na tela, ou com `confirm-close` em `<mad-drawer>` e `<mad-modal>`. Salvar, Voltar e Cancelar continuam fechando direto.
- **Campos de exibição:** `<mad-display-field>` ganha `model`, `display` e `key`: quando o valor é a chave de outra tabela, o campo mostra o nome do registro, como o combo mostra (um valor ou vários, inclusive de seleção múltipla).
- **App gerado:** os trechos de **Header & Footer Tags** das Propriedades do projeto passam a sair em todas as páginas do app: o do cabeçalho no fim do `<head>` e o do rodapé antes do `</body>`, nas telas do painel, no login e no site público.
- **Listagens:** a grade pinta a linha, o cartão ou só uma célula conforme o valor do registro, com `<mad-row-highlights>` e uma `<mad-row-highlight>` por regra (`when-field`/`when-op`/`when-value` ou `display-condition`, `tone` perigo/aviso/sucesso/info ou `color`, `cell` para só a célula). Vale a primeira regra que casar; a exportação não leva cor.
- **Listagens:** a condição das ações da linha (`when-op`) aceita também maior e menor (`gt`, `gte`, `lt`, `lte`), comparando números como números.
- **Temas:** cada unidade (empresa) pode ter o seu tema. No cadastro de Unidade, a seção Aparência escolhe o tema e se o usuário pode trocá-lo; quem entra na unidade já vê o tema dela, sem piscar o padrão.
- **Temas:** com a troca liberada, a escolha de tema de cada usuário vale só para a unidade em que ele a fez; com a troca travada, o seletor de temas some e vale sempre o tema da unidade.
- **Temas:** logo do cabeçalho e logos do login separados para o modo claro e o escuro. Ao alternar o sol/lua, o logo troca junto; tema com um logo só continua como antes.
- **Login:** a tela de login abre com o último tema usado naquele navegador e respeita o modo claro ou escuro do tema.

### Melhorias

- **Formulário:** a **Coluna inicial** da Coluna (`start` do `<mad-form-grid-item>`) passa a valer: a Coluna começa naquela coluna da Linha e ocupa o número de colunas do `span`. Sem ela, nada muda; no celular as Colunas continuam empilhadas.

### Correções

- **Formulários:** campo marcado como **Obrigatório** deixava salvar em branco. Agora o Salvar segura o envio e avisa no próprio campo; se ele pode ficar vazio, desligue Obrigatório. Republique o projeto para aplicar.
- **Formulários:** **Obrigatório quando** (`required-when`) não mostrava o asterisco nem impedia salvar com o campo vazio. Agora faz as duas coisas enquanto a condição valer. Republique o projeto para aplicar.
- **Formulários:** campo desabilitado por **Desabilitar quando** (`disabled-when`) ainda enviava e gravava o valor ao salvar. Agora não envia. Republique o projeto para aplicar.
- **Formulários:** **Somente leitura quando** (`readonly-when`) passa a travar também seleção, combo, caixa de marcar, rádio e interruptor, não só campos de texto. Republique o projeto para aplicar.
- **Formulários:** num combo que depende de outro campo e tem Preenchimento de campos, escolher o valor do campo de cima (o Cliente) apagava o texto que o usuário já tinha digitado no campo preenchido (o Título). Agora o texto digitado é mantido; ao esvaziar o combo, só é desfeito o que o próprio preenchimento escreveu e ninguém alterou. Republique o projeto para aplicar.
- **Formulários:** no combo com Sem resultados → Cadastrar novo, o nome digitado na busca não vinha preenchido no cadastro aberto na cortina lateral. Agora vem. Republique o projeto para aplicar.
- **Formulários:** num combo cuja lista é trocada pelo código da tela (`setItems` no On Change de outro campo), a lista filtrada voltava a mostrar todas as opções logo depois de carregar, quando a tela era redesenhada. Agora a lista filtrada é mantida, e o On Change do combo não é mais chamado quando só a lista muda e o valor escolhido continua o mesmo. Republique o projeto para aplicar.
- **Formulários:** no seletor de data e hora, o On Change do campo era chamado várias vezes enquanto a pessoa escolhia dia, hora e minuto, a primeira com a hora ainda zerada. Agora é chamado uma vez, quando a escolha é confirmada (Aplicar, Agora, Limpar ou clique fora), e só se o valor mudou. Republique o projeto para aplicar.
- **Formulários:** passar o foco muito rápido de um `<mad-numeric-field>` para outro (ou entre células numéricas da Lista de itens) podia travar a aba do navegador. O texto continua selecionado ao entrar no campo.
- **Formulários:** num campo de arquivo ou de imagem guardado no banco (`storage="db"`) com o mesmo registro aberto em duas abas, a aba que tinha enviado um arquivo o gravava de novo a cada Salvar, por cima do que a outra aba tinha trocado, e a aba que tinha removido o arquivo apagava o que a outra enviou depois. Agora cada Salvar só mexe no arquivo quando você o troca ou o remove naquela tela, e avisa quando o arquivo já foi trocado em outra tela. Republique o projeto para aplicar.
- **Formulários:** corrigida a acentuação de avisos que o usuário lê no app: CEP incompleto ("Informe 8 dígitos."), falha no envio de arquivo, arquivo sem pré-visualização, câmera da leitura de código, busca da documentação e a opção "Não" do `<mad-radio-field boolean>`. Republique o projeto para aplicar.
- **Formulários:** um `<script>` escrito dentro de uma tela aberta em cortina lateral (por exemplo, o JS de um componente próprio incluído no formulário) não executava, e um `<script src>` perdia o endereço ao navegar entre telas. Agora os dois executam. Republique o projeto para aplicar.
- **Formulários:** abrir pelo endereço a edição de um registro que não existe, ou que a pessoa não pode ver (o endereço do botão Editar da listagem), mostrava uma tela de erro técnica. Agora mostra o aviso "Registro não encontrado", com Voltar, ou Fechar na cortina lateral.
- **Formulários:** com Após salvar em Ir para outra página (ou Tela inteira), o aviso de que o registro foi salvo nunca aparecia. Agora aparece na página de destino. Republique o projeto para aplicar.
- **Formulários:** depois de corrigir um campo recusado e salvar com sucesso, a mensagem de erro continuava embaixo do campo até recarregar a tela. Agora ela sai no Salvar que passa.
- **Formulários:** quando o Salvar não gravava as linhas de uma Lista de itens (o formulário recebido não batia com a tela), a resposta dizia só "Registro salvo com sucesso!". Agora aparece o aviso "Linhas não gravadas", com o nome da lista e o que fazer.
- **Formulários:** numa Lista de itens com coluna de arquivo cuja pasta leva data e hora, as linhas deixavam de ser gravadas quando a pessoa fazia muitas ações na tela antes de salvar. Agora são gravadas.
- **Formulários:** no Avatar e na Assinatura, o **Tamanho máximo** e os **Tipos aceitos** valiam só no navegador; uma requisição alterada gravava qualquer arquivo. Agora valem também no Salvar, com a mensagem no campo. Republique o projeto para aplicar.
- **Formulários:** no Avatar, escrever os **Tipos aceitos** como extensão (`.png`) recusava qualquer foto. Agora vale a mesma regra dos outros campos de upload.
- **Formulários:** a Assinatura desenhada ou digitada saía sempre em PNG, mesmo com os **Tipos aceitos** só em JPEG. Agora sai num tipo aceito e dentro do **Tamanho máximo**; quando não cabe, avisa e não é aplicada.
- **Formulários:** nos **Anexos** (`<mad-attachments>`) e nos blocos com arquivo (`<mad-db-blocks>`), um arquivo acima do limite de envio do servidor era descartado e o item era gravado sem ele, com mensagem de sucesso. Agora nada é gravado e o aviso diz o arquivo e o limite. Republique o projeto para aplicar.
- **Formulários:** numa ação da tela que lê o arquivo com `$request->file()`, o arquivo recusado pelo servidor sumia e a ação seguia sem ele. Agora a ação para, com o aviso do arquivo e do limite.
- **Formulários:** no campo Imagem que guarda a foto na própria coluna (sem `storage`), os **Tipos aceitos** eram conferidos só pelo tipo que o envio declarava: uma requisição alterada gravava um JPEG dizendo ser PNG, ou uma imagem sem tipo. Agora o tipo é conferido pelo conteúdo da imagem. Republique o projeto para aplicar.
- **Formulários:** na **Lista de itens**, o **Tamanho máximo** de uma coluna de arquivo valia só no navegador; uma requisição alterada gravava arquivo de qualquer tamanho nas linhas. Agora vale também no Salvar, com o aviso do arquivo e do limite. Republique o projeto para aplicar.
- **Formulários:** quando uma ação trocava as opções de um Grupo de caixas, Checklist, Multi Entry ou Sort List com `setItems()`, o campo voltava sem nenhuma marca e o Salvar seguinte gravava a seleção vazia; no Checklist a ação nem respondia. Agora as marcas que continuam na lista ficam marcadas. Republique o projeto para aplicar.
- **Formulários:** num redesenho completo da tela, o DB Checkbox Group gravado em outra tabela voltava ao que estava salvo e desfazia o que o usuário tinha marcado e ainda não salvou. Agora ele mantém o que está na tela, como os outros campos de seleção múltipla.
- **Formulários:** num campo de seleção múltipla gravado por vírgula na própria coluna, o Salvar que chegava sem o formulário da tela, ou sem o campo (marcado numa ação anterior, campo desabilitado), tirava da coluna os itens que a lista não mostra e podia gravar a seleção num formato que o campo não lê. Agora sai da coluna só o que a tela mostrou marcado e o usuário desmarcou. Republique o projeto para aplicar.
- **Formulários:** campos de seleção múltipla com `separator` diferente de vírgula liam a coluna com o separador do campo, mas o Salvar gravava com vírgula, e na tela seguinte nada aparecia marcado. Agora a coluna é gravada com o separador do campo. Republique o projeto para aplicar.
- **Formulários:** ao consultar um CNPJ num formulário que também tem Consulta CEP, o CEP preenchido fazia uma segunda consulta que reescrevia o endereço com outra grafia e mostrava dois avisos. Agora o endereço do CNPJ é mantido e a segunda consulta só acontece quando o CNPJ não preenche todos os campos do CEP. Republique o projeto para aplicar.
- **Formulários:** no Preenchimento de campos do combo, os formatos CPF, CNPJ, CEP, telefone, moedas, inteiro, percentual e datas escolhidos na Transformação não eram aplicados e o valor entrava sem formatação; agora são aplicados. Número (1.234,56) passa a preencher com 2 casas, como o rótulo indica. Republique o projeto para aplicar.
- **Formulários:** a assinatura ou a imagem desenhada no formulário de um item (`<mad-detail-form>`, inclusive na cortina lateral) não era gravada ao salvar, e a coluna ficava vazia sem aviso. Agora é gravada, como no formulário próprio da tabela. Republique o projeto para aplicar.
- **Formulários:** o checkbox abria desmarcado no cadastro novo mesmo com Valor padrão (ou `checked` na tag); agora abre marcado quando o padrão é o valor ligado. Republique o projeto para aplicar.
- **Formulários:** a Entrada múltipla (`<mad-multi-entry-field>`) e a Lista ordenável (`<mad-sort-list-field>`) passam a abrir com o Valor padrão (lista separada por vírgula) no cadastro novo. Republique o projeto para aplicar.
- **Formulários:** no checklist que a tela grava pelo próprio código (`loadChecklist()` / `saveChecklist()`), uma marca de item que a lista de quem salva não mostra era gravada quando a tabela de ligação não tinha regras. Agora o Salvar é recusado com a mensagem no campo.
- **Formulários:** nesse checklist, a ligação com um item que a lista da tela não oferece (lista filtrada, item inativo) saía no Salvar sem ninguém desmarcar. Agora ela continua gravada.
- **Formulários:** nas telas Grupos, Perfis e Programas, quem salvava depois desfazia a ação que outra pessoa tinha tirado de um programa enquanto a tela estava aberta. Agora a mudança da outra pessoa fica e quem salva é avisado.
- **Formulários:** o aviso de marca mudada em outra aba passa a dizer em qual lista foi (o rótulo do checklist ou o nome da aba).
- **Formulários:** o Grupo de caixas (`<mad-checkbox-group-field>`, `<mad-dbcheckbox-group-field>`) e a Multi busca (`<mad-multi-search-field>`, `<mad-dbmulti-search-field>`) passam a abrir com o Valor padrão no cadastro novo, e o Salvar grava essas marcas na coluna ou na tabela de ligação. Ao editar um registro, vale o que está gravado. Republique o projeto para aplicar.
- **Formulários:** a Entrada múltipla (`<mad-multi-entry-field>`) abria vazia ao editar um registro; agora mostra os valores gravados. A Lista ordenável (`<mad-sort-list-field>`) passa a abrir na ordem gravada na coluna. Republique o projeto para aplicar.
- **Formulários:** o contador do Checklist passava do total da lista ("4 de 3 selecionados") quando o registro tinha marcas em itens que a lista não mostra. Agora conta só as marcas da lista e informa à parte quantas ficaram fora dela ("mais 2 fora da lista"), no idioma do app.
- **Formulários:** um campo ligado a uma coluna que o Model não aceita da tela (fora do `$fillable`, em `$guarded`, ou uma coluna de controle como `created_at`) salvava sem gravar o valor trocado e respondia só "Registro salvo com sucesso!". Agora a resposta avisa "Valor não gravado" com o nome do campo, a menos que o código da tela grave a coluna.
- **Formulários:** a lista que o código põe com `setItems()` num Radio, Checkbox em grupo, Multi entry, Lista ordenável, Checklist ou na versão de banco deles voltava inteira quando a tela era redesenhada. Agora o campo continua com a lista do código, também no primeiro desenho quando o `setItems()` está no carregamento da tela.
- **Formulários:** o aviso "Itens já removidos" de uma aba desatualizada citava "a linha 3 da lista" e o nome interno do anexo, não dizia que a edição feita na linha se perdeu e voltava a cada Salvar. Agora cita a linha pelo texto que a tela mostra e o anexo pelo nome exibido, avisa que a alteração não foi gravada e tira a linha da Lista de itens e do Detail Form.
- **Listagens:** o **Excluir** do `<mad-del>` numa listagem `<mad-grid self>` (a listagem gerada) respondia "Método não permitido" e não excluía nada, na linha ou dentro de um grupo de ações. Agora exclui, como no `<mad-grid model="…">`: só linhas que a listagem mostra, com aviso quando o registro já não está lá ou o cadastro recusa. Republique o projeto para aplicar.
- **Listagens:** a Variante **success**, **warning**, **info** e **ghost** da Ação Grid (`<mad-act variant="…">`, `<mad-nav variant="…">`) saía no botão neutro. Agora o botão da linha, o item do menu do grupo de ações e o botão do cartão saem na cor da variante (`ghost`, sem borda). Republique o projeto para aplicar.
- **Listagens:** na edição de data ou de data e hora na célula, o calendário reaberto antes de o salvamento anterior terminar mostrava a data antiga, e depois de um Esc mostrava o que tinha sido descartado. Agora ele abre com o valor que está sendo editado. Republique o projeto para aplicar.
- **Listagens:** no PDF exportado, a seta do período e os sinais de maior ou igual e menor ou igual na linha de filtros do cabeçalho (`{FILTERS}`) saíam como ponto de interrogação ("01/01/2026 ? 31/12/2026"). Agora o período sai em palavras, como no `{PERIOD}`: "de 01/01/2026 a 31/12/2026", "a partir de …", "até …". Republique o projeto para aplicar.
- **Listagens:** a navegação de uma ação da listagem com `params="{modo: ver}"` (o formato do painel) entregava à tela destino um parâmetro só, com o texto inteiro. Agora chega como `modo=ver`, com `{campo}` trocado pelo valor da linha, e um formato não reconhecido mostra aviso na tela.
- **Listagens:** a grade de painel sem o botão Excluir aceitava excluir um registro por uma requisição montada à mão, e as condições do Excluir (exibir quando, desabilitar quando) só escondiam o botão. Agora o servidor recusa a exclusão onde a tela não mostra o Excluir.
- **Importação de dados:** no PostgreSQL toda linha falhava, e no MySQL e no SQLite reimportar um registro trocava o código dele e apagava as colunas que não vinham no arquivo. Agora o registro que já existe (mesma chave ou campo único) é atualizado no lugar. Republique o projeto para aplicar.
- **Importação de dados:** arquivos "CSV UTF-8" e "CSV" do Excel são lidos corretamente, Sim/Não vira verdadeiro/falso, e uma coluna do mapeamento que falta no arquivo agora interrompe a importação com aviso, em vez de gravar vazio.
- **Importação de dados:** as linhas importadas recebem data, usuário e unidade de criação e de alteração, como as gravadas pelo formulário; com Multi-unidade elas podiam sumir da listagem.
- **Importação de dados:** no modo atômico, cada linha com erro mostra o próprio erro.
- **Importação de dados:** os templates passam a respeitar os **Grupos com acesso** e **Usuários com acesso**: quem não está neles não vê o template na lista nem o botão `<mad-import-btn>`, e não importa com ele; template inativo só aparece para administrador. Republique o projeto para aplicar.
- **Importação de dados:** o **Banco de Dados** não oferece mais as conexões internas do sistema, e a **Tabela destino** não lista as tabelas internas (`mad_*`); a importação para elas é recusada.
- **Importação de dados:** a ação **Modelo CSV** da lista de templates baixava "Arquivo modelo não encontrado."; agora baixa o modelo, e excluir o template apaga o arquivo dele.
- **Importação de dados:** ao editar um template ativo, o interruptor **Ativo** aparecia desligado, e salvar desativava o template.
- **Importação de dados:** escolher o **Banco de Dados** não apaga mais a tabela e o campo já escolhidos nas linhas do mapeamento.
- **Importação de dados:** o **Modelo CSV** gerado traz exemplos no formato de cada campo (número, data, valor, Sim/Não), prontos para importar.
- **Importação de dados:** o erro de cada linha aparece em frase ("O campo Nome é obrigatório.") em vez do texto técnico do banco, no resultado e no histórico; a lista **Campo CSV** da importação livre mostra os cabeçalhos de arquivos do Excel sem caracteres estranhos.
- **API:** `/api/import-templates` passa a exigir o acesso às telas de importação e às permissões de cada template; antes bastava estar logado.
- **Componentes:** o menu de botão direito (`<mad-context-menu>` e o `<mad-tree-context-menu>` da árvore) saía cortado dentro de uma coluna com rolagem, como a barra lateral de pastas. Agora ele aparece inteiro, por cima da tela, e fecha ao rolar a coluna ou a página.
- **Empresas (multi-banco):** provisionar de novo uma empresa com banco próprio não reexecuta mais todo o histórico do modelo de dados, que podia esvaziar uma coluna cujo nome foi reaproveitado. Agora só rodam as alterações que ainda faltam naquele banco, e uma alteração que falhar aparece como aviso na tela.
- **Depuração:** `mdm($valor)` e `mad_dump_modal($valor)` num método de tela davam erro "Call to undefined function mdm()". Agora abrem o modal de depuração com os valores e a linha do código que os chamou. Republique o projeto para aplicar.
- **API REST:** os filtros da listagem enviados em texto JSON (`filters={"status":{"eq":"open"}}`, a forma dos exemplos da documentação) passam a filtrar; antes a API devolvia todas as linhas. Texto inválido é recusado com erro 422, e filtro que não pôde ser aplicado volta listado em `meta.ignored_filters`.
- **API REST:** as mensagens de validação da API saem no idioma do app (português do Brasil, de Portugal e espanhol) em vez de inglês. Republique o projeto para aplicar.
- **API REST:** ao criar ou alterar um registro, a resposta passa a listar em `ignored` as chaves do corpo que não foram gravadas (nome antigo de uma coluna, erro de digitação), no registro e em cada linha de detalhe. Antes o valor sumia sem aviso.
- **Lista de itens:** com o Model escrito com namespace (`model="App\Models\Fin\Parcela"`), a lista abria sempre vazia ao editar um registro com linhas e o Salvar respondia que a classe não existia. Agora as duas formas (nome curto e com namespace) funcionam. Um apóstrofo nos textos da tag (`add-label="Adicionar item d'água"`) também deixa de aparecer com uma barra antes. Republique o projeto para aplicar.
- **Lista de itens:** o total no rodapé de uma coluna com soma (`sum`) arredondava sempre para 2 casas decimais, mesmo em colunas com mais casas (`decimals="3"` mostrava `3,74` em vez de `3,735`), e o evento **Ao totalizar** (`on-totalize`) recebia o mesmo valor arredondado. Agora o rodapé e o `<campo>_sum` respeitam as casas da coluna, e o evento passa a receber também `<campo>_sum_value`, a soma como número, pronta para cálculo. Republique o projeto para aplicar.
- **Lista de itens:** numa coluna de vários arquivos (`type="multifile"`), anexar um arquivo a uma linha que já tinha arquivos deixava só o novo no registro, e os antigos ficavam sobrando no disco; cada Salvar seguinte gravava o mesmo arquivo de novo, e o X de um arquivo já gravado não tinha efeito. Agora o arquivo novo é acrescentado aos que já estavam, é gravado uma vez só, e o X remove o arquivo do registro e do disco. Republique o projeto para aplicar.
- **Lista de itens:** numa coluna de tabela (`type="dbcombo"`), a linha cujo valor gravado não está na lista de quem edita (cadastro de outra unidade, usuário que a pessoa não enxerga, registro inativo) abria com o combo em "Selecione...", escondendo que havia um valor ali. Agora a linha mostra a opção "Registro atual (fora da sua lista)", selecionada, como já acontecia nos campos do formulário; dá para trocar por um item da lista ou limpar. Republique o projeto para aplicar.
- **Temas:** a tela de login na variante 3 sem imagem de fundo carregava uma foto de um site externo a cada abertura (e ficava vazia sem internet). Agora usa um fundo próprio. Republique o projeto para aplicar.
- **Formulário:** `$this->form->setItems('tipo', $itens, null, 'Escolha o tipo')` no `mount()` abria o combo sem a opção vazia e com a primeira opção da lista já escolhida. Agora a opção vazia com esse texto aparece desde a abertura da tela, no `<mad-select-field>` e no `<mad-dbcombo-field>`.
- **Segurança:** campos de seleção múltipla com consulta própria (`:query`) ou com opções fixas aceitavam, numa requisição alterada, um valor que a lista não oferece, inclusive o que a consulta da tela filtrou de propósito. Agora o Salvar é recusado, com a mensagem no campo; o que já estava gravado continua valendo. Republique o projeto para aplicar.
- **Segurança:** a chave de pareamento do Driver REST e as credenciais do armazenamento S3 do projeto passam a ficar cifradas no `storage/` do app; o que já estava gravado continua valendo e é cifrado no primeiro uso.
- **Permissões:** dois Salvar no mesmo instante nas telas de Usuários, Grupos, Perfis e Programas podiam gravar a mesma ligação duas vezes. O banco passa a recusar a repetida, e as ligações repetidas que já existiam viram uma só na atualização, sem mudar o que cada pessoa pode fazer.
- **Usuários:** com o Licenciamento ligado, salvar um usuário apagava o vínculo com uma unidade que outro administrador tinha criado com a tela aberta, junto com os perfis e os módulos dele. Agora o Salvar só remove as unidades tiradas naquela tela.
- **Avisos de alteração em outra aba:** depois de salvar numa cortina (Usuários da unidade, Perfis e módulos, módulos da licença), o aviso de que outra pessoa mudou algo pedia "Atualize a tela" com a tela já fechada. Agora pede para abrir o cadastro de novo.
- **Usuários da unidade:** com a tela aberta, o Salvar devolvia o valor antigo de Ativo, Administrador da unidade, nome, e-mail e login que outra pessoa tinha mudado (reativava o vínculo desativado, devolvia a administração). Agora grava só o que foi mudado naquela tela e avisa o que a outra pessoa mudou.
- **Campos de exibição:** com `format="money"`, o valor 1234.56 aparecia como R$ 123.456,00; com `format="date"`, datas como 05/10/2026 apareciam com dia e mês trocados. `visible-when` também passa a valer no `<mad-display-field>`.
- **Período:** as setas do calendário de `<mad-daterange-field>` passam a andar os dois meses juntos, sempre consecutivos. Antes, voltar o mês da esquerda deixava a direita parada e um mês sumia da vista; vale também para o filtro de Período do dashboard.
- **Bloco de itens (`<mad-db-blocks>`):** uma requisição alterada conseguia renomear, alterar ou remover um item de outro registro (no esqueleto, o rótulo da caixa de correio de outro usuário), gravar uma coluna que o bloco não edita e mover o item para outro registro. Agora o servidor só mexe nos itens que o bloco mostra e só grava os campos que ele edita.
- **Bloco de itens (`<mad-db-blocks>`):** o item novo ou editado pelo formulário do bloco aceitava a chave de um cadastro de outra unidade. Agora as regras `exists` do `rules()` do Model valem também aqui, como nas linhas de detalhe.
- **Detail Form:** nas linhas, um campo de seleção múltipla gravado por vírgula aceitava, numa requisição alterada, uma marca que a lista do campo não oferece, e uma Imagem aceitava arquivo acima do Tamanho máximo ou de um tipo não aceito. Agora as linhas têm as mesmas conferências do formulário principal.
- **Detail Form:** editar uma linha que tem arquivo dava erro: em modal ou cortina lateral a edição não abria, e na própria tela os campos depois do arquivo ficavam com os valores da linha anterior, que o Atualizar gravava. Agora a edição abre com todos os campos da linha e o arquivo dela é mantido.
- **Apps gerados:** migration nova, mudança no `.env.example` (como o `APP_TIMEZONE`), no `artisan`, em `bin/`, `deploy/` e nos arquivos de `public/` que não são assets passam a chegar aos apps gerados junto com a versão do framework.
- **Banco de dados:** com o modelo de dados num banco próprio, o `php artisan mad:schema:sync` de cada publicação não roda mais de novo todo o histórico do modelo quando uma tabela dele foi excluída ou renomeada — o que podia esvaziar uma coluna cujo nome foi reaproveitado. Alteração que falha passa a aparecer como aviso, e o comando termina com erro.
- **Multiempresa (Dedicado):** a pessoa de uma empresa que ainda não teve o banco provisionado não entra mais no banco principal sem aviso. O login, a troca de empresa ou unidade e o "Entrar como" mostram "O banco desta empresa ainda não foi criado. Peça ao administrador para provisionar.", e a API responde 403.
- **Login:** com o app atrás de proxy ou balanceador, as senhas erradas de uma pessoa não bloqueiam mais o login de todos nem o do dono da conta: o limite de tentativas conta cada visitante pelo endereço dele. Declare o proxy em `TRUSTED_PROXIES` no `.env`.
- **Login:** entrar com uma conta válida não zera mais o limite de tentativas do endereço, que continua barrando quem testa senhas em muitos usuários.
- **App gerado:** quando a rede caía no meio de uma ação (Salvar de formulário, clique de botão, filtro), nada aparecia na tela e o usuário ficava sem saber se a ação valeu. Agora aparece o aviso "Não foi possível falar com o servidor. Confira a conexão e tente de novo.", uma vez só mesmo com várias ações caindo juntas.
- **Planilha:** o que era digitado entre o clique em Salvar e a resposta do servidor sumia sem ter sido gravado. Agora as linhas ficam travadas e esmaecidas até o Salvar responder, e, se o servidor não responder, a Planilha avisa que nada foi salvo e mantém o que foi digitado.
- **Documentos (GED):** o link compartilhado de um documento não fica mais gravado em texto puro no banco; quem lê o banco não consegue abrir o documento. Os links já enviados continuam abrindo e podem ser copiados de novo na tela.
- **Instalação:** o `.env` criado pelo instalador deixa de ser legível por qualquer usuário do servidor (permissão 0640); um `.env` que já existia mantém a permissão que tinha.
- **Chat IA (Mad Coding Plan):** quando o chat não pode responder, o app publicado passa a dizer o motivo — chat desligado no projeto, franquia semanal esgotada (com a data em que volta), franquia de teste esgotada, assinatura ou plano sem o recurso, app sem vínculo com o MadBuilder — em vez de uma falha genérica de autenticação.
- **Quadro (Kanban):** o e-mail pedido com `MailService::send` no código que roda ao mover um cartão se perdia nos apps com banco SQLite, como o Teste Online, e o movimento demorava alguns segundos. Agora o e-mail entra na fila assim que o movimento é gravado, e não sai quando o movimento é recusado.
- **E-mail:** `MailService::send` chamado no meio de uma gravação em andamento (transação) espera a gravação terminar para pôr o e-mail na fila; se ela for desfeita, o e-mail não sai.
- **Documentos (PDF):** a Imagem dinâmica passa a imprimir a foto enviada pelos campos Upload e Imagem gravando em disco, a imagem guardada em base64 no banco e imagens de endereço `https://`, que antes saíam só com o texto alternativo. Endereços da rede interna continuam bloqueados. Republique o projeto para aplicar.

### Atenção

- **Listagens:** os **Parâmetros** da Ação Grid (`params="{origem: lista, cliente: {cliente}}"` ou `:params="['origem' => …]"`) passam a chegar ao método com as chaves do painel: `$extras['cliente']`, e não mais como lista na ordem declarada. Método que lia `$extras[0]` deve passar a ler pela chave. Parâmetros escritos como lista (`:params="['a', 'b']"`) continuam lista.
- **Formulários:** nos campos de seleção múltipla com `:query` própria ou com opções fixas, o Salvar passa a recusar a marca nova que não está entre as opções que a tela ofereceu (as fixas, as que a consulta carregou ou as que o código trocou com `setItems()`), com o aviso "Um dos itens marcados não pode ser gravado" no campo. Campos com "Cadastrar novo"/"Adicionar" e `mode="manual"` não mudam. Se a tela precisa gravar um item fora da lista, atribua o valor no código do Salvar (`$form->set()`).
- **Bloco de itens (`<mad-db-blocks>`):** a edição de um campo só (`blockUpdate`) aceita os campos de `edit-fields` ou, sem eles, os do `$fillable` do Model. Se a tela edita um campo fora dessas listas, declare-o em `edit-fields`.
- **Listagens:** a grade com um botão próprio que chamava a exclusão da grade sem declarar `<mad-del>` passa a ter a exclusão recusada ("Requisição inválida"). Declare o `<mad-del>` na grade, com as condições de quando ele vale.

## [5.141.2] — 2026-10-09

### Correções

- **Listagens:** numa coluna verdadeiro/falso (como Ativo) com selo `badge="1:success:Ativo|0:danger:Inativo"`, as linhas falsas apareciam com um selo vazio. Agora mostram o selo do `0`, também no PDF, na planilha, nas linhas de detalhe e no campo de exibição. Republique o projeto para aplicar.

## [5.141.1] — 2026-10-09

### Correções

- **Listagens:** a opção **Exibir quando… › Função** e o **Configurar expressão** das ações da grid (Editar, Excluir, ações próprias e as do menu "…") eram ignorados, e o botão aparecia em toda linha. Agora a regra decide linha a linha; vale também para as ações dos cartões do Kanban. Republique o projeto para aplicar.

## [5.141.0] — 2026-10-09

### Novidades

- **Empresas:** no modo de um banco por empresa, o Provisionar banco passa a copiar para o banco novo os dados das tabelas marcadas como compartilhadas no MadBuilder (como estado, cidade e status). Provisionar de novo traz só o que falta. Republique o projeto para aplicar.

### Correções

- **Unidades:** trocar de unidade pelo selo no topo mostrava o botão "Trocar de empresa" e o aviso "Empresa alterada!", mesmo sem mudar de empresa. Agora o botão diz "Trocar Unidade" e o aviso, "Unidade alterada!". Republique o projeto para aplicar.
- **Empresas:** a empresa nova era salva como inativa, porque o interruptor Ativo vinha desligado, e por isso não aparecia no campo Empresa da Nova Unidade. Agora empresa e unidade novas abrem com Ativo ligado. Republique o projeto para aplicar.

## [5.140.3] — 2026-10-09

### Correções

- **Calendário:** dois cliques seguidos num horário, num evento ou no botão Novo abriam o formulário duas vezes, uma cortina lateral sobre a outra. Agora abre uma só; vale também para a agenda por recurso e para o Gantt. Republique o projeto para aplicar.

## [5.140.2] — 2026-10-09

### Correções

- **Campos:** `<mad-money-field>` e `<mad-numeric-field>` abriam com 0,00 quando o registro não tinha valor, e apagar o valor gravava 0. Agora o campo abre vazio, apagado grava vazio e o `empty-as` passa a valer. Zero digitado continua sendo zero. Republique o projeto para aplicar.
- **Campos:** campo numérico em branco ligado a uma coluna numérica que não aceita vazio derrubava o salvamento, no formulário e nas linhas de detalhe. Agora grava 0, como o dinheiro e o decimal já gravavam.

## [5.140.1] — 2026-10-09

### Correções

- **Botões:** `$this->form->disable()` e `hide()` não mudavam o botão criado no Studio. Agora o botão atende pelo ID definido no painel (ou pelo `name`), e `hide('btn_aprovar')` sem escopo esconde o botão. Republique o projeto para aplicar.

## [5.140.0] — 2026-10-09

### Novidades

- **Layout:** o `<mad-separator>` ganhou aparência própria: `color` (cor da linha), `thickness` (espessura em px), `line-style` (`solid`, `dashed`, `dotted` ou `double`) e `spacing` (espaço acima e abaixo). Sem as props nada muda: linha fina contínua na cor da borda do tema.
- **Layout:** no separador com texto, `label-align="left"` ou `"right"` encosta o texto num dos lados; o padrão continua centralizado.

## [5.139.1] — 2026-10-09

### Correções

- **Formulários:** o "Valor padrão" definido no Studio não aparecia ao abrir um cadastro novo em vários campos (texto, número, spinner, seleção, rádio, interruptor e combos de tabela). Na edição continua valendo o valor gravado. Republique o projeto para aplicar.

## [5.139.0] — 2026-10-09

### Novidades

- **Formulários:** `label-position="right"` no `<mad-switch-field>` põe a chave primeiro e o texto logo depois, juntos. Sem a prop nada muda: texto à esquerda e chave na ponta direita da coluna.
- **Formulários:** `valign` no `<mad-form-grid>` alinha os campos da linha na vertical: `top`, `center` ou `bottom`. Serve para um switch ou checkbox ao lado de um campo com label, que ficava sempre no topo da coluna.

## [5.138.0] — 2026-10-08

### Novidades

- **Formulários:** o combo com valor ganhou um × ao lado da seta: um clique limpa o campo sem abrir a lista. Aparece quando o campo pode ficar vazio (tem a opção em branco e não é obrigatório). Com o foco no campo, Delete faz o mesmo.

### Correções

- **Formulários:** no Firefox, o primeiro clique no combo abria a lista sem o cursor na busca; era preciso clicar de novo para digitar.

## [5.137.0] — 2026-10-08

### Novidades

- **Formulários:** o combo aceita `no-search`, que abre a lista sem a caixa de busca. Vale no `<mad-select-field>` (também com `multiple`) e no `<mad-dbcombo-field>`; setas, Enter e a letra inicial continuam escolhendo o item.
- **Formulários:** `allow-empty` no `<mad-select-field>` põe a opção em branco no topo da lista sem precisar de `placeholder`. No `<mad-dbcombo-field>`, `no-empty` tira essa opção e o campo já abre no primeiro registro.

### Correções

- **Formulários:** depois de escolher um item no combo não havia como deixar o campo vazio de novo. A opção em branco voltou a aparecer no topo da lista, menos em campo obrigatório.
- **Formulários:** o combo vazio mostrava sempre "Selecione...", mesmo com outro texto no `placeholder`.

## [5.136.5] — 2026-10-08

### Novidades

- **E-mail:** a aba E-mail das Preferências ganhou o botão **Enviar e-mail de teste**: envia na hora com o que está na tela, antes de salvar, e mostra a resposta do servidor quando ele recusa.
- **E-mail:** a aba E-mail das Preferências mostra no topo por onde os e-mails do app estão saindo (servidor da tela, configuração do servidor ou envio desligado) e lista os últimos e-mails que não saíram.
- **Editor HTML:** comando `php artisan mad:html-clean <Model> <coluna> [--dry-run]` para limpar o conteúdo de Editor HTML que já está gravado. Só regrava o registro em que há algo a tirar.
- **Formulários:** `screen-only` na tag do campo, ou `$this->form->screenOnly('campo')` no `mount()`, declara um campo só de tela: o Salvar não o grava nem avisa.
- **Lista de itens:** `saveDetailItems()` aceita `only: [...]` (as colunas que copia de cada linha) e `fieldList:` (o nome da lista, quando a tela tem duas sobre a mesma tabela).
- **Listagens:** a Ação Grid (`<mad-act>`) passa a aceitar **Tooltip** (`title`), **Cor custom** (`color`), **Campo ID** (`id-field`) e **Parâmetros** (`params="{chave: valor, outra: {campo}}"` ou `:params`). Os parâmetros chegam ao método depois do id, como lista, na ordem declarada e com `{campo}` trocado pelo valor da linha: `public function onAprovar($id, array $extras = [])`.
- **Listagens:** o `<mad-del>` aceita as mesmas condições do `<mad-act>`: `display-condition`, `when-field` com `when-value`/`when-in`/`when-nin` e `disabled-field`. O `<mad-nav>` também passa a aceitar `when-*` e `disabled-*`.
- **Listagens:** a ação em lote que abre outra tela (`<mad-bulk-action target="…">`) segue a permissão da tela de destino, como o `<mad-nav>`.
- **Calendário:** `SuaAgenda::visibleEvent($id)` devolve o evento só quando a agenda o mostra a quem está logado. Use no formulário dos eventos para conferir a chave antes de abrir, salvar ou excluir.

### Melhorias

- **Código:** `MadUserError::message($e)` passa a devolver uma frase específica para as recusas mais comuns do banco (valor repetido, campo obrigatório, registro em uso, texto maior do que o permitido, banco ocupado) e "Registro não encontrado." para `findOrFail()`. Em tela sem login use `MadUserError::publicMessage($e)`, que nunca diz qual foi a recusa.
- **Teste Online:** quando uma tela falha ao abrir, o app avisa o teste de tela do agente de IA, que deixa de tratar a tela como funcionando. O aviso só existe dentro do Teste Online: o app publicado responde como antes.
- **Teste Online:** o aviso de erro enviado ao teste de tela não leva mais valores de consultas ao banco, caminhos do servidor nem senhas.
- **Listagens:** ação mal configurada deixa de sumir em silêncio. Com o modo de depuração ligado, uma faixa acima da grade diz qual ação e por quê: `<mad-act>` sem **On Click** nem **Navigate**, `method` e `navigate` juntos (vale o método), `drawer`/`row` sem `navigate`, tag que o grupo de ações não aceita, grupo sem ações. O mesmo texto vai para o log.
- **Listagens:** a célula que está sendo gravada fica esmaecida quando o servidor demora a responder.

### Correções

- **Segurança:** o registro aberto num formulário não pode mais ser trocado pelo navegador ao salvar ou excluir. Uma requisição adulterada gravava em outro registro e nas linhas dele, mesmo com trava de dono no `onEdit`. Republique o projeto para aplicar.
- **Segurança:** o passo do assistente (wizard) deixou de aceitar valor vindo do navegador, que permitia pular a validação de uma etapa, e um perfil sem **Incluir** não cria mais registro por requisição adulterada.
- **Segurança:** a verificação em duas etapas, a troca obrigatória de senha e o aceite dos termos não podem mais ser pulados por uma requisição adulterada no login. Republique o projeto para aplicar.
- **Segurança:** em app com mais de uma unidade ou empresa, um DB Combo, busca ou listagem sobre a tabela de usuários mostrava os usuários de todas as unidades e empresas. Agora mostra só os das unidades de quem está logado. Republique o projeto para aplicar.
- **Segurança:** a cortina Perfis e módulos do cadastro de usuários grava sempre no usuário e na unidade da linha que foi aberta; uma requisição adulterada não troca mais esse par. Republique o projeto para aplicar.
- **Segurança:** quem tinha acesso a um formulário conseguia gravar, com uma requisição adulterada, colunas do registro que a tela não tem (o status, o saldo, a senha). Agora o formulário só aceita do navegador os campos que a tela tem; o resto é ignorado e registrado no log do app. Vale para formulário em página, cortina lateral, janela, registro único, wizard e cadastro novo. Republique o projeto para aplicar.
- **Segurança:** na Lista de itens e no Detail Form, a mesma requisição gravava colunas da linha que a grade não mostra. Agora, de cada linha, só são aceitas as colunas da grade e do editor.
- **Segurança:** o cadastro rápido do combo (**Cadastrar novo**) aceitava colunas a mais na requisição. Agora só aceita o texto digitado e os campos configurados no combo.
- **Segurança:** a chave gerada pelo banco, as colunas de data e autor de criação, alteração e exclusão e a empresa do registro não são mais gravadas a partir da tela, nem quando existe um campo com esse nome.
- **Segurança:** quem tinha acesso a uma listagem conseguia, com uma requisição adulterada, derrubar o filtro fixo dela (o que restringe as linhas a um dono, a uma unidade ou a uma situação), trocar a tabela consultada e fazer a busca procurar em colunas que a tela não mostra. As ações de filtro passam a aceitar só os filtros que a tela tem e o período; a tentativa com outro nome é ignorada e registrada no log do app. Vale também para Kanban, calendário e dashboard. Republique o projeto para aplicar.
- **Segurança:** a senha do servidor de e-mail das Preferências era gravada em texto puro no banco. Agora fica cifrada; a que já estava gravada é cifrada na atualização.
- **Segurança:** quando o banco recusava uma gravação (banco ocupado, valor repetido, campo obrigatório), as telas de Usuários, cadastro, login, redefinição de senha e instalação mostravam a mensagem técnica inteira: a instrução SQL com os dados digitados, inclusive a senha já criptografada. Agora aparece uma frase que diz o que fazer ("O campo E-mail já está sendo utilizado.", "O sistema está ocupado no momento. Aguarde alguns segundos e tente de novo.") e o detalhe vai só para o log do app, sem a senha. Vale também para as demais telas de administração. Republique o projeto para aplicar.
- **Segurança:** o log do app e as telas de erro do modo de desenvolvimento não gravam nem mostram mais o valor de senha, token ou chave quando registram um erro do banco.
- **Segurança:** o conteúdo de um campo Editor HTML podia ser gravado com script quando a requisição do Salvar era adulterada, e esse script rodava no navegador de quem abrisse a tela que mostra o texto. Agora o conteúdo é limpo sempre que chega ao campo: em formulário de página, cortina lateral, janela, wizard (inclusive no **Avançar** que grava a cada etapa) e nas linhas de um Detail Form. Republique o projeto para aplicar.
- **Segurança:** o Editor HTML e a coluna `html` da listagem (`<mad-col html />`) passam a limpar o conteúdo que vem do banco antes de mostrá-lo. Conteúdo gravado antes desta versão deixa de ser executado nesses dois lugares.
- **Segurança:** o Salvar das Preferências também deixou de mostrar a mensagem técnica do banco quando falha.
- **Segurança:** as chaves de API de IA (OpenRouter e Anthropic) e a chave secreta do reCAPTCHA das Preferências eram gravadas em texto puro no banco, e a do reCAPTCHA voltava preenchida para a tela. Agora ficam cifradas e o campo vem sempre vazio: em branco, o Salvar mantém a que está gravada. O que já estava gravado continua funcionando e é cifrado na atualização ou no primeiro Salvar das Preferências. Republique o projeto para aplicar.
- **Segurança:** a tela **PHP Info** mostrava as variáveis do servidor, entre elas a chave do app e as senhas de banco e de e-mail. Agora mostra só a versão, a configuração e os módulos do PHP.
- **Segurança:** a tela **Session dump** mostrava os tokens do Copilot e da Central de Comando e o código de verificação. Agora mostra que a variável existe, sem o valor.
- **Segurança:** os e-mails que aguardam na fila (redefinição de senha, convite, código de verificação) ficavam legíveis no banco. Agora ficam cifrados até o envio.
- **Segurança:** a semente do aplicativo autenticador (verificação em duas etapas) ficava em texto puro no banco: quem lesse um backup gerava os códigos de qualquer usuário. Agora fica cifrada. As sementes já gravadas continuam funcionando e são cifradas na atualização ou no próximo login com o código. Republique o projeto para aplicar.
- **Segurança:** o código de verificação enviado por e-mail ficava legível na sessão gravada no banco. Agora fica só a impressão digital dele.
- **Segurança:** o Upload Múltiplo em outra tabela, a seleção múltipla em outra tabela e os campos de arquivo gravavam com as definições que o navegador devolvia junto do formulário. Com o formulário de outra tela do mesmo app, uma requisição adulterada gravava e apagava anexos e ligações em uma tabela que a tela não usa. Agora cada tela só grava os campos que ela mesma desenhou; o resto é ignorado e registrado no log do app. Republique o projeto para aplicar.
- **Segurança:** em Kanban, organograma, PDV, conciliação e planilha, uma requisição adulterada conseguia trocar a configuração da tela pela de outra tela aberta na mesma sessão. A chave dessa configuração deixou de aceitar valor enviado pelo navegador.
- **Segurança:** num app com Multi-unidade, a seleção múltipla gravada por vírgula na própria coluna (grupo de caixas, select com caixas, multi busca e checklist sobre uma tabela) aceitava, numa requisição alterada, o item de outra unidade ou o usuário que quem salva não enxerga. Agora o Salvar é recusado, com a mensagem no campo; o que já estava gravado continua valendo. Republique o projeto para aplicar.
- **Segurança:** os arquivos das linhas de uma Lista de itens ou de um Detail Form eram gravados com as definições que o navegador devolvia junto do formulário. Com o formulário de outra tela do mesmo app, uma requisição adulterada mandava o arquivo para outra pasta ou outra tabela. Agora cada tela só grava os arquivos das linhas como ela mesma os desenhou. Republique o projeto para aplicar.
- **Agente de IA:** o teste de tela volta a ser avisado quando uma tela do Teste Online quebra ao abrir, em vez de seguir como se ela tivesse carregado. Publique o projeto de novo no Teste Online para aplicar.
- **Formulários:** ao salvar uma Lista de itens com uma linha nova acima das existentes (arrastada para o topo), as outras linhas eram apagadas e recriadas com outros códigos. Agora só a linha nova é criada e as demais são atualizadas. Republique o projeto para aplicar.
- **Formulários:** a linha removida de uma Lista de itens ou de um Detail Form passa a respeitar a exclusão lógica da tabela e as regras do Model (auditoria, regra que impede a exclusão).
- **Formulários:** quando as linhas de uma Lista de itens ou de um Detail Form não carregavam ao abrir o registro, o Salvar apagava as que já existiam. Agora ele só remove a linha que a tela mostrou e o usuário tirou.
- **Formulários:** com o mesmo registro aberto em duas abas (ou por duas pessoas), a linha ou o anexo que uma removeu voltava quando a outra salvava. Agora não volta, e quem salva é avisado de que o item já tinha sido removido.
- **Formulários:** anexos enviados pelo Upload Múltiplo em modo tabela eram apagados ao salvar quando a mesma tabela também aparecia na tela como Detail Form ou Lista de itens. Agora são mantidos, e o Upload não apaga anexo que não chegou a mostrar.
- **Formulários:** nos campos de seleção múltipla gravados em outra tabela (Checkbox Group, Select com caixas, Multi Search e Checklist, em `mode="table"`), salvar o registro apagava e recriava todas as ligações: as colunas extras da tabela de ligação voltavam vazias e as ligações trocavam de código. Agora só a ligação que mudou é gravada. Republique o projeto para aplicar.
- **Formulários:** quando as marcas ou as opções de um desses campos não carregavam ao abrir o registro, o Salvar apagava todas as ligações. Agora ele só desmarca o que a tela mostrou marcado e o usuário desmarcou.
- **Formulários:** com a lista de opções filtrada, salvar o registro apagava a ligação com um item que a lista não mostrava. Essa ligação agora é mantida.
- **Formulários:** depois que uma ação redesenhava a tela, os campos de seleção múltipla voltavam sem nenhuma marca, e o Salvar seguinte gravava a seleção vazia. Agora as marcas são mantidas.
- **Formulários:** com o mesmo registro aberto em duas abas (ou por duas pessoas), a opção que uma desmarcava voltava quando a outra salvava, e a que uma marcava sumia. Agora a aba desatualizada não desfaz o que a outra fez, e quem salva é avisado.
- **Formulários:** na Lista de itens com coluna Arquivos (`type="files"`), quando os arquivos de uma linha não carregavam ao abrir o registro, o Salvar apagava todos. Agora só é apagado o arquivo que a célula mostrou e o usuário removeu.
- **Formulários:** a coluna Arquivos da Lista de itens abria sempre vazia, e o Salvar apagava os arquivos da linha, quando a tabela dos arquivos não tinha a coluna `storage` ou quando a chave da tabela de itens não se chamava `id`. Agora os arquivos aparecem e são mantidos.
- **Formulários:** com duas abas, o arquivo que uma anexava numa linha da lista sumia quando a outra salvava. Agora é mantido.
- **Formulários:** na lista de marcar com busca (`<mad-checklist-field>` e `<mad-dbchecklist-field>`), salvar com texto na busca ou com o filtro "somente selecionados" ligado desmarcava todos os itens que a busca escondia, sem aviso. Agora a busca só esconde: o que estava marcado continua marcado. Republique o projeto para aplicar.
- **Formulários:** nos campos de marcar várias opções gravados na própria coluna, por vírgula (Checklist, Checkbox Group, Select com caixas e Multi Search, com opções fixas ou de banco), salvar o registro tirava da coluna o item marcado que a lista não mostrava: opção inativa, lista filtrada ou opção que não carregou. Esse item agora é mantido. Republique o projeto para aplicar.
- **Formulários:** o `<mad-dbcheckbox-group-field>` gravado por vírgula abria sem nenhuma opção marcada, e salvar o registro apagava a seleção. Agora ele abre com o que está gravado.
- **Formulários:** com o mesmo registro aberto em duas abas (ou por duas pessoas), nos campos gravados por vírgula a opção que uma marcava sumia quando a outra salvava, e a que uma desmarcava voltava. Agora a aba desatualizada não desfaz o que a outra fez, e quem salva é avisado.
- **Formulários:** salvar um registro devolvia, para toda coluna sem campo na tela, o valor de quando a tela foi aberta. Se outra tela, outra pessoa ou outro processo tivesse mudado o status, o saldo ou uma data nesse intervalo, a mudança era desfeita sem aviso. Agora o Salvar grava só os campos que a tela tem e o que o código da tela atribui. Vale para formulário em página, cortina lateral, janela, registro único e wizard. Republique o projeto para aplicar.
- **Formulários:** na Lista de itens e no Detail Form, as colunas da linha que a grade não mostra também voltavam ao valor de quando a tela abriu. Agora só são gravadas as colunas que a grade ou o editor têm, a não ser que o código da tela mude o valor.
- **Formulários:** coluna de data e hora com `casts` no Model e sem campo na tela mudava de hora a cada Salvar em apps com fuso diferente de UTC. Agora ela não é mais tocada.
- **Formulários:** quando um campo de tabela apontava para um registro que quem edita não enxerga (usuário de outra unidade, item inativo ou excluído), o campo abria em "Selecione..." e o Salvar apagava o valor. Agora o valor fica, mostrado como "Registro atual (fora da sua lista)", sem revelar o nome. Republique o projeto para aplicar.
- **Formulários:** o Salvar também apagava o valor de um DB Combo, DB Select ou DB Radio quando a lista de opções não carregava. Agora o valor fica.
- **Formulários:** `<mad-dbradio-field>` abria o registro sem opção marcada e o Salvar gravava a última opção da lista. Agora abre na opção gravada e grava a marcada.
- **Formulários:** o que o usuário digitava num campo que não é coluna da tabela era descartado e a tela respondia "salvo com sucesso". Agora o campo gerado pela plataforma que ficou sem coluna recusa o Salvar, com a mensagem no campo, e nos demais casos a tela avisa o que não foi gravado.
- **Formulários:** o campo Upload (`<mad-file-field>`) não conferia o **Tamanho máximo** nem os **Tipos aceitos**, e arrastar e soltar aceitava qualquer arquivo. Agora os dois valem ao escolher e ao arrastar (com aviso na hora) e no Salvar (erro no campo, nada é gravado). A mensagem diz o tamanho do arquivo e o limite.
- **Formulários:** o Upload Múltiplo tirava da lista, sem avisar, os arquivos acima do **Máximo de arquivos** e do **Tamanho máximo**. Agora um aviso diz o que ficou de fora e por quê, e os limites e os **Tipos aceitos** também valem ao arrastar e no Salvar.
- **Formulários:** um arquivo acima do limite de envio do servidor era descartado e o registro era salvo sem o anexo, sem aviso. Agora o campo avisa antes de enviar e, quando o servidor recusa o arquivo ou o envio inteiro, a tela mostra o tamanho e o limite e nada é salvo.
- **Formulários:** no campo Imagem, o **Tamanho máximo** não valia (o limite era sempre 5 MB) e escolher **Imagens (todas)** ou extensões em **Tipos aceitos** recusava qualquer arquivo. Agora os dois funcionam, a imagem recusada deixa de ser enviada no Salvar e o campo sem tipos configurados passa a aceitar WebP. O envio de imagem da Assinatura também aceita **Imagens (todas)**.
- **Formulários:** arquivo de extensão que o app não grava por segurança (como `.svg` e `.xml`) passa a ser recusado ao escolher, com aviso no campo, e não só depois do Salvar.
- **Formulários:** no campo Imagem que guarda a foto na própria coluna (sem `storage`), o **Tamanho máximo** e os **Tipos aceitos** podiam ser contornados numa requisição adulterada. Agora valem sempre no Salvar.
- **Formulários:** um registro cuja foto já gravada (campo Imagem sem `storage`) era maior que o **Tamanho máximo** do campo não podia ser salvo sem trocar a foto. Agora a foto que já estava gravada não é conferida de novo; o limite vale para a imagem nova.
- **Formulários:** com a mesma tela aberta em dois lugares, salvar um checklist gravado com `saveChecklist()` (Usuários, Grupos, Perfis, Programas e Planos do app base) desfazia a marca feita na outra aba. Agora cada Salvar grava só o que mudou naquela tela e avisa o que a outra pessoa marcou ou desmarcou.
- **Banco de dados (SQLite):** com o app em uso por mais de uma pessoa ao mesmo tempo, salvar um registro podia falhar com "database is locked". Agora a gravação espera a outra terminar. Republique o projeto para aplicar.
- **Permissões:** nas telas de Usuários, Grupos, Perfis e Programas, buscar na lista antes de salvar tirava do cadastro os itens que ficavam fora da busca; em Grupos, Perfis e Programas, as ações liberadas deles também eram apagadas. Agora só muda o que foi marcado ou desmarcado.
- **Upload:** no Upload Múltiplo (`<mad-multi-file-field>`) e na coluna Arquivos da Lista de itens (`type="files"`), salvar de novo sem recarregar a tela regravava os arquivos recém-enviados: o anexo trocava de código a cada Salvar e, com o arquivo gravado no banco (`storage="db"`), era duplicado. Agora o arquivo é enviado e gravado uma vez só.
- **Upload:** quando o Salvar falhava depois de um anexo ter sido removido, o registro continuava com o anexo, mas o arquivo já tinha saído do disco. Agora o arquivo só é apagado quando o Salvar dá certo.
- **Upload:** numa tela redesenhada inteira depois de uma ação, o Upload Múltiplo gravado em outra tabela (`mode="table"`) aparecia sem os anexos e o Salvar seguinte apagava todos. Agora os anexos continuam na tela e no registro.
- **Upload:** no Upload Múltiplo gravado na própria coluna (`<mad-multi-file-field>` sem `mode="table"`), com duas abas, o arquivo que uma anexava sumia do registro quando a outra salvava e ficava sobrando no disco; e o arquivo que uma removia voltava ao registro, já sem o arquivo no disco. Agora cada aba só mexe no que ela mesma mostrou.
- **Upload:** quando o Upload Múltiplo por vírgula abria sem os arquivos do registro, o Salvar apagava todos. Agora só é apagado o arquivo que o campo mostrou e o usuário removeu.
- **Upload:** nos campos de arquivo único gravados no disco (`<mad-file-field>`, `<mad-image-field>`, avatar, assinatura e a coluna de arquivo da Lista de itens), remover ou trocar o arquivo o apagava do disco na hora. Se o Salvar falhasse depois, o registro continuava apontando para um arquivo que não existia mais. Agora o arquivo antigo só sai do disco quando o Salvar dá certo, e o arquivo novo de um Salvar que falhou não fica sobrando.
- **Upload:** com `file-name="original"` ou `"record"`, enviar um arquivo com o mesmo nome do que já estava gravado trocava o conteúdo mesmo quando o Salvar falhava. Agora a troca só acontece quando o Salvar dá certo. Vale também para o Upload Múltiplo e para a coluna Arquivos.
- **Upload:** depois de trocar um arquivo único e salvar, cada novo Salvar na mesma tela enviava e gravava o arquivo de novo, com outro nome; no campo de arquivo, remover logo depois de salvar não removia. Agora o arquivo é gravado uma vez só e o Remover vale sem recarregar a tela.
- **Upload:** com duas abas, a que estava desatualizada devolvia ao registro o arquivo único que a outra tinha trocado ou removido, e a que tinha removido um arquivo apagava o que outra pessoa enviasse depois. Agora o arquivo que está no registro só é trocado ou removido por quem o vê, e quem salva é avisado.
- **Usuários:** salvar o cadastro de uma pessoa desligava a verificação em duas etapas que ela tivesse ligado enquanto o cadastro estava aberto. Agora o que a tela não mostra fica como está.
- **Usuários:** as telas **Minha conta**, **Usuários** e **Usuários da unidade** levavam para o navegador, junto com o cadastro, a senha embaralhada e a semente do autenticador. Agora nenhuma das duas sai do banco.
- **Usuários:** duplicar um usuário copiava a verificação em duas etapas dele, e o aplicativo de uma pessoa gerava os códigos da outra. A conta duplicada nasce sem.
- **Usuários:** com a cortina **Perfis e módulos** de um usuário aberta em dois lugares (duas pessoas ou duas abas), quem salvava por último desfazia o perfil ou o módulo que o outro tinha marcado e devolvia o que ele tinha desmarcado. Agora o Salvar inclui só o que foi marcado e remove só o que foi desmarcado naquela tela. Republique o projeto para aplicar.
- **Usuários:** quando outra pessoa marca ou desmarca um perfil ou um módulo enquanto a tela está aberta, o Salvar avisa o que ela mudou e pede para atualizar a tela.
- **Banco de dados:** numa conexão por Driver REST com a chave em somente leitura, comandos de estrutura (`TRUNCATE`, `DROP`, `CREATE`, `ALTER`) deixam de ser executados em MySQL e MariaDB — antes só os de dados eram barrados, dando a falsa impressão de que a trava funcionava. Republique o projeto para aplicar.
- **Banco de dados:** com a escrita liberada, o console do Studio volta a criar `trigger`, `procedure` e `function` com corpo `BEGIN ... END` em SQLite, MySQL e MariaDB — antes eram recusadas com "Múltiplas instruções SQL não são permitidas". Republique o projeto para aplicar.
- **Listagens:** o botão **Limpar** de uma listagem com `:filters` num `<mad-grid model="…">`, ou com o filtro fixo declarado na classe, tirava também esse filtro e mostrava todas as linhas da tabela. Agora ele limpa o que sempre limpou (filtros do usuário, busca, filtros de coluna e ordenação) e não toca no filtro fixo.
- **Listagens:** a edição na célula gravava qualquer valor: abaixo do mínimo, acima do máximo, fora das opções do select ou do combo e texto em coluna numérica. Agora o servidor confere o valor pelo que a coluna declara (`edit-min`, `edit-max`, `edit-opts`, o combo com seus filtros, data válida) e pela regra do campo em `rules()` do Model; o valor recusado não é gravado e o motivo aparece na célula e num aviso.
- **Listagens:** a edição na célula e o **Excluir** do `<mad-del>` só alcançam linhas que a listagem mostra. Antes, uma requisição adulterada editava ou excluía qualquer linha da tabela, por cima do filtro fixo.
- **Listagens:** o **Excluir** do `<mad-del>` respondia "Registro excluído com sucesso." mesmo sem excluir nada: quando a linha já tinha sido excluída por outra pessoa, quando ela não pertencia à listagem ou quando o Model recusava a exclusão. Agora o aviso diz o que aconteceu e a linha que continua no banco continua na tela.
- **Listagens:** editar na célula uma coluna declarada entre chaves (`field="{estoque}"`) dava erro. O número de linhas por página pedido pelo navegador passa a ter teto: 100, ou o `per-page` da tela quando ele é maior. E uma listagem com `require-filter` não é mais destravada por uma requisição adulterada.
- **Listagens:** numa listagem com coluna calculada (`evaluate`), as células calculadas e o total do rodapé viravam `0,00` ao trocar de página, buscar, filtrar, ordenar ou mudar o **Por página**, e só voltavam com F5. O saldo acumulado (`running`) e a coluna calculada do PDF exportado tinham o mesmo defeito. Republique o projeto para aplicar.
- **Listagens:** o rodapé de totais somava só a página exibida, enquanto a exportação trazia o total de tudo. Agora o rodapé soma o resultado inteiro da listagem (todas as linhas que passam pelos filtros, pela busca e pelo filtro fixo): é o mesmo número em qualquer página e o mesmo **TOTAL GERAL** da planilha e do PDF.
- **Listagens:** o total do rodapé não mudava depois de editar na célula, de excluir uma linha ou de salvar um registro pelo formulário em cortina lateral. Agora ele acompanha a alteração sem recarregar a tela.
- **Listagens:** coluna calculada com `sort` gerava erro de SQL ao clicar na seta do cabeçalho. Agora o clique ordena pelo valor calculado. Quando a fórmula usa coluna de outra tabela (`{categoria->comissao}`), a coluna não oferece a seta.
- **Listagens:** na coluna calculada, um valor negativo colado no operador (`{a}-{b}` com `b` negativo), em notação científica ou com zero à esquerda fazia a célula mostrar 0 ou um número errado.
- **Listagens:** uma requisição com argumento de tipo errado nas ações da listagem (por exemplo, o número da linha em forma de lista na edição na célula, ou texto no **Por página**) respondia com erro técnico. Agora responde "Requisição inválida. Atualize a tela e tente de novo.", sem alterar nada.
- **Listagens:** na edição na célula, reabrir o editor logo depois de confirmar um valor podia terminar com o valor antigo gravado por cima do novo, sem aviso. O editor reaberto mostrava o valor de antes, e a chegada da resposta do servidor gravava sozinha o que estivesse no campo (o valor antigo, ou o que estava pela metade). Agora o editor reaberto parte do valor que você confirmou, a resposta que chega não fecha nem altera o editor aberto e nada é gravado sem você confirmar.
- **Listagens:** com os campos sempre visíveis (`edit-mode="inline"`), ir de uma célula para a vizinha da mesma linha com Tab fazia o campo em que você já estava digitando perder o cursor, e gravava o texto pela metade. Agora a linha só é redesenhada quando você sai dela.
- **Listagens:** paginar, buscar, ordenar ou filtrar com o editor de uma célula aberto gravava o que estava sendo digitado, sem confirmação. Agora o editor continua aberto com o que você digitou quando a linha segue na tela; se a linha saiu da tela, a digitação é descartada e um aviso informa que ela não foi gravada.
- **Listagens:** quando o salvamento de uma célula não chegava ao servidor (queda de conexão), a célula voltava ao valor anterior sem dizer nada. Agora aparece o aviso de que a alteração não foi gravada.
- **Listagens:** o editor aberto por duplo clique ou pelo lápis já abre com o cursor no campo, em qualquer linha (antes só na primeira).
- **Listagens:** cada salvamento na célula fazia dois pedidos ao servidor (o segundo só para o rodapé de totais). Agora é um só.
- **Listagens:** a Ação Grid com **Navigate** (`<mad-act navigate="…">`) não aparecia na linha. Agora ela navega como um `<mad-nav>`, respeitando **Abrir em** (`drawer`, `row`).
- **Listagens:** o `<mad-del>` dentro de um grupo de ações (`<mad-action-group>`) não aparecia no menu, e um grupo só com ele nem era desenhado. Num `<mad-grid model="…">` (grade de página ou painel) o grupo inteiro não aparecia.
- **Listagens:** a ação configurada com confirmação em **Popover** (`confirm-popover`) executava direto, sem perguntar.
- **Listagens:** com **Ações sem permissão = Ocultos**, a ação em lote que o perfil não tem continuava na barra de seleção, cinza. Agora ela some, como os outros botões. No modo **Desabilitados** ela continua cinza e passa a mostrar a dica do motivo ao passar o mouse.
- **E-mail:** o servidor, a porta, o usuário, a senha e o remetente preenchidos em Preferências › E-mail não tinham efeito: os e-mails saíam sempre pela configuração do servidor (`.env`). Agora, com **Enviar os e-mails por este servidor** ligado, valem para todos os e-mails do app (redefinição de senha, convite, código de verificação, notificações, os enviados pelas telas e os que já estão na fila) e passam na frente do `.env`. Republique o projeto para aplicar.
- **E-mail:** o Template Global não era aplicado aos e-mails enviados pelo código das telas (`MailService::send`) nem às notificações por e-mail dos fluxos de aprovação.
- **E-mail:** com o envio desligado (`MAIL_MAILER=log`, o padrão do app publicado), redefinição de senha, convite e código de verificação deixavam de sair sem nenhum registro. Agora cada e-mail que não sai fica em `storage/logs/mail.log`, com destinatário, assunto e motivo (nunca o conteúdo), com qualquer `LOG_LEVEL`, e aparece em Preferências › E-mail. Falha de envio também fica registrada. Republique o projeto para aplicar.
- **E-mail:** o texto de apoio de **Enviar os e-mails por este servidor** dizia "Desligado…" mesmo com a opção ligada. Agora acompanha o estado.
- **E-mail:** sem modelo gravado nas Preferências, o e-mail do código de verificação saía com um texto simples, diferente do modelo que a tela mostra. Agora usa o mesmo modelo.
- **Preferências:** os campos de servidor da aba E-mail tinham os rótulos em inglês em todos os idiomas.
- **Preferências:** os campos de senha e de chave (servidor de e-mail, IA e reCAPTCHA) ganharam o botão **Apagar**, com confirmação, para remover o valor gravado.
- **Preferências:** com a chave do app (`APP_KEY`) trocada, a senha e as chaves gravadas aparecem como não configuradas, com o aviso para informar de novo, e o app deixa de enviar o valor ilegível ao servidor de e-mail, ao provedor de IA e ao provedor de cobrança.
- **Preferências:** com a tela **Preferências** aberta em dois lugares (duas pessoas ou duas abas), quem salvava por último desfazia o que o outro tinha gravado, em qualquer aba. O mesmo acontecia com o que outra tela gravava nesse intervalo, como a configuração de cobrança e as colunas de listagem de cada usuário. Agora o Salvar grava só o que foi alterado naquela tela. Republique o projeto para aplicar.
- **Preferências:** quando outra pessoa altera uma preferência enquanto a tela está aberta, o Salvar avisa quais campos mudaram e pede para atualizar a tela. Se as duas alteraram o mesmo campo, vale o último Salvar, e o aviso diz isso.
- **Preferências:** salvar as Preferências sem mexer nos **Termos de uso** podia zerar o aceite de todos os usuários. Agora o aceite só é zerado quando o texto dos termos muda.
- **Cadastro e redefinição de senha:** uma falha do banco nessas telas públicas não revela mais se o e-mail informado já tem conta.
- **Editor HTML:** cor do texto, cor de fundo, alinhamento, sublinhado, tamanho de fonte, recuo e a borda da tabela eram perdidos ao salvar. Agora a formatação do editor é gravada inteira.
- **Cobrança:** salvar as Preferências com a tela de Cobrança sendo alterada em outra aba desfazia as credenciais do provedor recém-gravadas.
- **Cobrança:** a tela **Cobrança › Configurações** tinha o mesmo defeito: o provedor, a régua de inadimplência e os meios de pagamento voltavam ao valor de quando a tela abriu. Passa a seguir a mesma regra.
- **Login:** a senha digitada ficava guardada na tela entre um passo e outro (unidade, termos, código de verificação, troca de senha) e ia e voltava do navegador a cada passo. Agora é conferida uma vez e não fica guardada.
- **Login:** depois de uma conta conferir o código de verificação e parar na troca de senha, dava para entrar com outra conta, na mesma tela, sem o código dela. Agora cada usuário e senha digitados começam do zero.
- **Login:** conta com a verificação por aplicativo ligada e sem semente gravada entrava com um código que não dependia de segredo nenhum. Agora o login é recusado.
- **Login:** a troca de senha obrigatória podia ser feita sem o código da verificação em duas etapas. Agora só depois dele.
- **Minha conta:** o QR code e a chave manual do autenticador aparecem só durante a ativação e não são mostrados de novo depois de confirmada, cancelada ou com a tela reaberta. Desativar a verificação em duas etapas passa a apagar a semente.
- **Lista de itens e Detail Form:** na tela que grava as linhas pelo código (`loadDetailRows()` + `saveDetailItems()`), salvar devolvia as colunas que a lista não mostra ao valor de quando a tela abriu, desfazendo o que outra tela tivesse gravado. Agora são gravadas as colunas da lista e só o que o código da tela mudou.
- **Lista de itens e Detail Form:** num app com Multi-unidade, a linha aceitava, numa requisição alterada, o cliente ou o usuário de outra unidade, mesmo sem ele aparecer no combo da linha. Agora o Salvar é recusado e a mensagem diz a lista, a linha e o campo.
- **Lista de itens e Detail Form:** quando um botão ou o gancho de carga da tela mudava uma coluna que a lista não mostra, o Salvar regravava também as outras colunas ocultas da linha com o valor de quando a tela abriu, desfazendo o que outra pessoa tinha gravado. Agora só a coluna alterada é gravada.
- **Checklist:** `saveChecklist()` apagava e recriava todas as marcas a cada Salvar, e as colunas da ligação que o checklist não mostra voltavam ao padrão. Agora só a marca que mudou é incluída ou removida.
- **Checklist:** com `saveChecklist()`, salvar desmarcava os itens que quem salva não enxerga (de outra unidade), porque eles não aparecem no checklist dessa pessoa. Agora continuam marcados.
- **Lista de itens:** trocar o valor de uma coluna com **Ao alterar** (`on-change`) duas vezes seguidas, ou alterar valores rapidamente numa lista com `on-totalize`, podia deixar na linha o resultado da PRIMEIRA escolha (por exemplo, o preço do produto anterior) e o total desatualizado, e era isso que o Salvar gravava. Os pedidos da lista agora saem um de cada vez, na ordem em que você fez as mudanças. Vale também para a coluna que depende de outra (`depends-on`): limpar ou trocar o campo pai com as opções a caminho não enche mais o dependente com as opções do valor anterior.
- **Checklist e seleção múltipla em outra tabela:** uma marca de item de outra unidade, enviada numa requisição alterada, virava ligação. Agora o Salvar é recusado, com a mensagem no campo.
- **API REST:** nas linhas de detalhe, a conferência da chave de outro cadastro podia ser contornada informando a chave de uma linha de outro registro.
- **Verificação em duas etapas:** quem tinha a senha de uma conta podia tentar códigos de verificação sem limite: bastava recomeçar o login a cada erro. Agora, no 5º código errado vindo do mesmo endereço, a verificação daquela conta fica bloqueada por 15 minutos para aquele endereço, e informar a senha certa de novo não libera antes do prazo. Vale para o código do aplicativo e para o código por e-mail. Republique o projeto para aplicar.
- **Verificação em duas etapas:** quando os códigos errados vêm de vários endereços, a conta inteira fica bloqueada pelo mesmo prazo ao somar 15. Quem erra de um lugar só não impede o dono da conta de entrar de outro.
- **Verificação em duas etapas:** a conta bloqueada não recebe novo código por e-mail, e cada bloqueio fica registrado no log do app (quem, de onde e por quanto tempo, sem o código digitado).
- **Licenciamento:** os **Módulos avulsos** da licença, nas telas da unidade e da empresa, tinham o mesmo defeito e passam a seguir a mesma regra. O módulo avulso que continua marcado não é mais regravado a cada Salvar.
- **Calendário:** arrastar ou redimensionar só vale para evento que a agenda mostra a quem está logado. Antes, uma requisição adulterada movia um evento escondido pelo `<mad-calendar-filter>`, pelo critério do `onSearch()`, pelo filtro por unidade ou pelos recortes do Model.
- **Calendário:** a agenda de um usuário podia sair com o filtro avaliado para outro (por exemplo `<mad-calendar-filter :value="session('userid')">`) quando a sessão dele ainda não tinha desenhado a agenda. Agora cada sessão usa só a configuração que ela mesma desenhou.
- **Calendário:** quando o arrastar é recusado, a agenda é redesenhada e o evento volta ao lugar. Os avisos "Operação não autorizada." e o de arrastar desabilitado saem acentuados e traduzidos.
- **Gantt:** em tela escrita como subclasse de `MadGanttComponent`, o arrastar padrão só reagenda tarefa que a consulta da tela (`buildQuery()`) devolve. Antes, uma requisição adulterada reagendava qualquer tarefa da tabela.
- **Usuários da unidade:** o Salvar do administrador da unidade trocava os perfis e os módulos da pessoa pelo que a tela mostrava, removendo o perfil que o dono do sistema tinha dado com ela aberta. Agora grava só o que foi marcado ou desmarcado naquela tela e avisa o que a outra pessoa mudou.

### Atenção

- **Reatividade (MadWire):** um campo ligado por `mad:model` a `recordId`, `registroId` ou `editingId` deixa de receber o valor do navegador. Esses nomes guardam o registro aberto e só o código da tela os altera.
- **Usuários:** com Multi-unidade, empresas ou Licenciamento ligados, a tabela de usuários (`mad_iam_user`) segue a regra dos demais cadastros: cada pessoa vê os usuários da unidade em que está (no modo "todas as unidades", os de todas as suas). Para alguém aparecer em outra unidade, vincule-o a ela em Usuários, aba Unidades. Quem tem a tela Usuários continua vendo todos, e projeto sem separação por unidade ou empresa não muda.
- **Código:** `User::find()` e `User::query()` deixam de achar usuário de outra unidade fora das telas de administração. Onde isso é necessário (avisar um gestor de outra unidade, por exemplo), use `User::allUnits()->find($id)`; num componente, passe `:query` com `User::allUnits()`.
- **Código:** os eventos `deleting` e `deleted` do Model da linha filha passam a rodar quando a linha é removida pela tela, também em `saveDetailItems()`. Um `deleting` que devolve `false` mantém a linha.
- **Código:** uma linha enviada com a chave de um registro que não existe mais deixa de ser recriada como linha nova. Para incluir uma linha, envie-a sem a chave.
- **Código:** os eventos `deleting` e `deleted` do Model da tabela de ligação passam a rodar quando uma opção é desmarcada, e um `deleting` que devolve `false` mantém a ligação. Na coluna Arquivos da Lista de itens, o Model que recusa a exclusão passa a manter também o arquivo no disco.
- **Código:** no Upload Múltiplo por vírgula, o caminho enviado como "mantido" que não está na coluna do registro deixa de ser gravado nela.
- **Código:** a coluna que a tela não tem só é gravada quando o código a atribui: `$this->form->set('coluna', $valor)`, os extras de `fill()` e de `save()`, ou a atribuição no próprio registro. Para voltar a gravar tudo o que a tela carregou, chame `$this->form->rewriteLoaded()` antes do `save()`, ou `rewriteLoaded('status', 'saldo')` para colunas específicas.
- **Código:** atribuir no registro uma coluna que a tela não tem, antes de `$this->form->save($registro)`, passa a valer. Antes o formulário gravava por cima o valor de quando a tela abriu.
- **Código:** a regra vale para `form->save()` e `form->fillRecord()` quando o formulário foi carregado com o registro (`fill($registro)`). Quem carrega com `fill($registro->toArray())` ou grava com `$registro->fill((array) $this->form->getData())` continua gravando todas as colunas. `getData()` não mudou: continua devolvendo todas as colunas do registro.
- **Código:** numa linha de Lista de itens ou Detail Form, o valor que o código põe numa coluna fora da grade (`setRows()`, gancho `onSaveDetail`) continua sendo gravado; o valor que só voltou do navegador igual ao que estava no banco não é mais.
- **Código:** campo criado só no navegador (por JavaScript) ou valor enviado por `MadWire.call(el, 'acao', [], {campo: valor})` ou `MadWire.set()` precisa ser declarado no `mount()` da tela: `$this->form->accept('campo')`. Sem isso o valor é ignorado, e o log do app diz qual campo foi recusado e em qual tela. Campos `<mad-*>`, campo HTML escrito no Blade com `mad:model` e campos de `MadMessage::confirm(...)->field(...)` não precisam de nada.
- **Código:** numa Lista de itens ou Detail Form, valor posto por JavaScript numa coluna que a lista não tem deixa de ser gravado. Inclua a coluna na lista (`<mad-field-list-column field="coluna" type="hidden" />`) ou preencha pelo servidor (`setRows()`, gancho `onSaveDetail`).
- **Código:** `created_at`, `updated_at`, `deleted_at`, as colunas de quem criou, alterou ou excluiu, a chave gerada pelo banco e `tenant_id` (em tabela isolada por empresa) não são mais gravados a partir de um campo da tela. Para gravá-los, atribua no registro ou use `$this->form->save($registro, ['coluna' => $valor])`.
- **Código:** `setProp()` e `clearFilter()` só escrevem em filtro da tela (propriedade pública `string` ou `array` declarada na tela, fora de `$notFilterProps`) e no período (`mes`, `ano`, `dtIni`, `dtFim`, `preset`). Chamada com outra propriedade, como `setProp('aba', 'x')` ou `setProp('search', 'x')`, deixa de ter efeito e o log do app diz qual propriedade foi recusada e em qual tela. Para mudar pelo navegador uma propriedade que não é filtro, ligue o campo com `mad:model` ou crie uma ação na tela.
- **Código:** numa listagem que chama `parent::mount()`, a query string da abertura só preenche os filtros da tela e o período. `?search=…`, `?sortBy=…` e os outros nomes da própria grade deixam de ser lidos da URL. `currentFilters()`, `drillTo()`, `filterStateSnapshot()` e `totalActiveFilters()` de uma listagem também passam a considerar só os filtros da tela e o período.
- **Código:** na edição na célula, a regra do campo em `rules()` do Model passa a valer (antes só valia no formulário). Uma coluna obrigatória não pode mais ser esvaziada pela célula, e um select editável só aceita as chaves de `edit-opts`.
- **Código:** `MadUserError::message($e)` passa a tratar como erro técnico também a exceção de biblioteca (envio de e-mail, chamada HTTP, Eloquent): a tela mostra o aviso genérico em vez do texto da biblioteca. Para mostrar um texto seu, capture a exceção e lance uma `\RuntimeException` com a frase para o usuário.
- **Código:** `$this->form->get()`, `getData()` e as linhas de um Detail Form passam a devolver o conteúdo de um Editor HTML já limpo. Mídia embutida (`<iframe>`, vídeo), `<style>`, formulários e atributos fora da lista de `docs/editor-html.md` são removidos, também nos modelos de e-mail e nos termos de uso editados em Preferências.
- **Código:** a listagem que sobrescreve `query()`, `_buildQuery()`, `_runQuery()`, `_autoQuery()`, `loadData()`, `_normalizeRows()`, `_applyEvaluates()` ou `_computeTotals()` continua com o total calculado sobre as linhas carregadas (a página), agora com o aviso **nesta página** quando há mais linhas do que a página mostra. `_computeTotals()` continua somando as linhas carregadas; o rodapé da tela passa por `_footerTotals()`.
- **Código:** coluna calculada com `sort` cujo `field` também é uma coluna do banco passa a ordenar pela fórmula, não mais pela coluna.
- **Código:** regra `exists` escrita à mão sobre um cadastro separado por unidade, empresa ou usuário passa a recusar ("selecionado é inválido") o valor que o registro já tinha e que quem edita não enxerga: antes o campo o enviava vazio. Faça a regra valer só quando o valor muda, com `Rule::when(...)`; exemplo em `docs/multi-tenancy.md`. Models gerados pelo MadBuilder já saem assim ao republicar.
- **Código:** tela própria que mostra várias linhas de uma tabela chave-valor num formulário só pode usar o mesmo recurso: `$this->form->valuesLoaded('fonte', $valores)` no `mount()` e `$this->form->valuesChanged('fonte', $valores)` no Salvar, que devolve as chaves alteradas naquela tela.
- **Código:** quem lê `two_factor_secret` do usuário recebe o valor cifrado: use `$user->twoFactorSecret()` para ler e `$user->setTwoFactorSecret()` para gravar. `$user->toArray()` e o JSON do usuário deixam de trazer `password` e `two_factor_secret`.
- **Código:** `LoginForm::$pendingPassword` deixou de existir, e o código de verificação por e-mail não fica mais em `session('2fa_email_code')['code']`.
- **Código:** `MadWire.call()` passa a devolver o desfecho da chamada (`{ ok: true }` ou `{ ok: false, reason: 'network' | 'server' | 'error' | 'client' }`); antes devolvia `undefined`. Existe também `MadWire.enqueue(componente, fn)` para quem fala com o servidor por conta própria e precisa respeitar a ordem das chamadas do componente.
- **Código:** em calendário com `beforeEventUpdate()` ou `afterEventUpdate()` próprios, os dois deixam de ser chamados quando o evento não é da agenda: a recusa acontece antes. O evento que ficou de fora só pelo filtro que o usuário escolheu na tela, ou pela semana visível, continua podendo ser movido.
- **Código:** o arrastar do calendário e o do Gantt passam a buscar o registro pela coluna do `id-field` (antes, sempre pela chave primária do Model) e, para um registro que não está na tela, respondem com um aviso em vez do diálogo de erro.
- **Código:** o endereço de eventos (`getEvents`) chamado numa sessão que nunca desenhou a agenda devolve lista vazia. Antes ele aproveitava a configuração desenhada por outra sessão. Quem consome esse endereço de fora da tela precisa abrir a agenda na mesma sessão antes.
- **Formulários:** em tabela filha com exclusão lógica (`deleted_at`), a linha removida da lista deixa de ser apagada de vez e fica marcada como excluída, como o registro principal. Se a tabela tem índice único (pedido + produto, por exemplo), a linha excluída continua ocupando o índice, e incluir o mesmo item de novo acusa registro duplicado.
- **Formulários:** em tabela de ligação com exclusão lógica (`deleted_at`), a opção desmarcada deixa de ser apagada de vez e fica marcada como excluída. Marcar a mesma opção de novo devolve a mesma linha, com as colunas extras que ela tinha.
- **Formulários:** a ligação com um item que a lista de opções não mostra (lista filtrada) deixa de ser removida ao salvar. Para removê-la pela tela, o item precisa aparecer na lista.
- **Formulários:** nos campos gravados por vírgula, o item que a lista de opções não mostra deixa de sair da coluna ao salvar. Para tirá-lo pela tela, ele precisa aparecer na lista. A opção marcada agora entra no fim da coluna, e as que já estavam ficam na ordem em que estavam.
- **Formulários:** salvar uma tela aberta há mais tempo passa a mostrar o aviso "Itens já removidos" quando outra pessoa já desmarcou uma opção, removeu um anexo ou trocou um arquivo que essa tela ainda mostrava. O restante é salvo; atualize a tela para ver a situação atual.
- **Formulários:** campo que não é coluna, em que o usuário digita e que o código da tela não lê, não valida nem usa numa condição `visible-when`, passa a mostrar o aviso "Valor não gravado" depois de salvar. Se o campo é só de tela (lido por JavaScript, por exemplo), declare-o com `screen-only` na tag ou `screenOnly()` no `mount()`.
- **Formulários:** tela gerada com um campo que ficou com o nome antigo de uma coluna renomeada deixa de salvar enquanto esse campo tiver valor. Abra a tela no editor e escolha a coluna do campo.
- **Formulários:** campos de Upload, Upload Múltiplo e Imagem que já tinham **Tamanho máximo**, **Máximo de arquivos** ou **Tipos aceitos** preenchidos passam a recusar o que está fora dessas regras. Confira os valores no painel; campo sem nada configurado continua como estava.
- **Formulários:** no campo Imagem, a foto da câmera e a imagem recortada ou girada saem em um tipo que o campo aceita e dentro do **Tamanho máximo** (a qualidade é reduzida para caber). O **Tamanho máximo** aceita decimais (`2,5MB`).
- **Formulários:** nos campos de seleção múltipla sobre uma tabela (`model=`) gravados por vírgula, o Salvar passa a recusar a marca de um item que a pessoa logada não enxerga mais (mudou de unidade ou foi excluído com a tela aberta), com o aviso "Um dos itens marcados não pode ser gravado" no campo. Campo com `:query` própria ou com opções fixas continua como estava. Se a tela precisa gravar um item fora da lista, atribua o valor no código do Salvar (`$form->set()` ou os extras do `save()`).
- **Banco de dados:** numa conexão por Driver REST em somente leitura, `SET`, `USE` e qualquer comando que não seja uma consulta passam a ser recusados (antes alguns executavam). Use uma conexão com escrita liberada para esses casos.
- **E-mail:** os campos de servidor de Preferências › E-mail só valem com **Enviar os e-mails por este servidor** ligado. App que já tinha esses campos preenchidos continua enviando como antes (pelo `.env`) até alguém ligar a opção. Antes de ligar, confira com **Enviar e-mail de teste**.
- **E-mail:** com um Template Global gravado, os e-mails enviados por código com `MailService::send` passam a sair com a moldura. Para enviar sem ela, passe `false` no sexto argumento: `MailService::send($para, $assunto, $html, [], [], false)`. Um corpo que já é um documento HTML completo não recebe a moldura.
- **E-mail:** as Preferências › E-mail valem para o app inteiro: todas as empresas e unidades enviam pelo mesmo servidor e com o mesmo remetente.
- **E-mail:** a senha do servidor de e-mail depende da `APP_KEY` do app. Se a chave for trocada, digite a senha de novo em Preferências › E-mail.
- **E-mail:** os e-mails na fila passam a depender da `APP_KEY`: os que estiverem aguardando no momento de uma troca de chave não são enviados e vão para a lista de falhas.
- **Conteúdo antigo:** o que foi gravado antes desta versão continua no banco como entrou. Se o seu app escreve esse conteúdo num Blade próprio, num documento ou num e-mail com `{!! !!}`, rode `php artisan mad:html-clean <Model> <coluna> --dry-run` para ver o que seria limpo e depois sem `--dry-run`, ou exiba com `{!! \Mad\Util\MadHtmlSanitizer::sanitize($valor) !!}`.
- **Listagem:** a coluna `html` mostra o valor do banco limpo. HTML com script, evento, `<svg>` ou atributo `data-*` vindo do banco deixa de aparecer; para HTML montado pelo código, use um transformador na coluna.
- **Preferências:** código que lê uma preferência de segredo direto do banco ou por `SystemPreferenceService::getPreferences()` (`smtp_pass`, `ai_openrouter_api_key`, `ai_anthropic_api_key`, `google_recaptcha_secret_key`) passa a receber o valor cifrado. Leia com `SystemPreferenceService::secret('ai_openrouter_api_key')`. `BRecaptcha::verify()` continua aceitando a chave como está gravada.
- **Preferências:** esvaziar o campo **Secret Key** do reCAPTCHA e salvar não apaga mais a chave: em branco mantém. Para apagar, use o botão **Apagar** do campo.
- **Preferências:** os segredos dependem da `APP_KEY` do app. Se ela for trocada, informe-os de novo, ou mantenha a chave anterior em `APP_PREVIOUS_KEYS`. Enquanto a chave secreta do reCAPTCHA estiver ilegível, o reCAPTCHA não é exigido no login.
- **Preferências:** o Salvar não grava mais os valores padrão que a tela mostra quando não há nada gravado (modelos de e-mail, dias de retenção do GED, validade da senha): a preferência só passa a existir no banco quando o valor é alterado. O app usa o mesmo padrão nos dois casos.
- **Listagens:** o número do rodapé de totais muda nas listagens com mais de uma página: passa a ser o total de tudo, não o da página. A coluna que o banco não consegue somar (coluna de outra tabela como `{categoria->comissao}`, fórmula que usa uma delas, texto, saldo acumulado, atributo calculado no Model) continua somando a página e o rodapé dela diz **nesta página**. O relatório (`per-page="0"`) não muda.
- **Listagens:** confirmar o editor da célula sem alterar o valor (Enter, clicar fora, passar com Tab) não chama mais `onInlineSave`. Quem sobrescreveu `onInlineSave` contando com a chamada em todo blur deixa de recebê-la quando o valor não mudou.
- **Listagens:** telas que tinham um `<mad-act navigate="…">` ou um `<mad-del>` dentro de grupo passam a mostrar esses botões, que antes não apareciam. Numa listagem `<mad-grid self>` o `<mad-del>` não tem método embutido (ele é do `<mad-grid model="…">`): use `<mad-act method="onDelete" … danger />`.
- **Listagens:** quem monta a ação em código com `GridAction::make(...)->params([...])` passa a ter `{campo}` trocado pelo valor da linha nos textos dos parâmetros (antes iam como escritos). Campo que a linha não tem fica como foi escrito.
- **Listagens:** o botão de ação em lote recusado pelo perfil sai com `aria-disabled="true"` e `data-mad-deny` no lugar de `disabled` (igual aos botões de linha). CSS ou teste do app que procurava `:disabled` nesse botão precisa procurar `[data-mad-deny]`.
- **Login:** depois da senha, a pessoa tem 10 minutos para concluir os passos seguintes. Passado o prazo, com a página recarregada ou depois de 5 códigos errados, o app pede usuário e senha de novo. Quem estiver no meio de um login no momento da atualização também. Quem já está logado não é afetado.
- **Segurança:** a semente do autenticador depende da `APP_KEY` do app. Se a chave for trocada sem a anterior em `APP_PREVIOUS_KEYS`, quem usa aplicativo autenticador não consegue entrar: o login avisa que o código não pôde ser conferido, e a verificação em duas etapas da conta precisa ser desligada no banco para a pessoa ativar de novo.
- **Banco:** semente com 32 caracteres ou mais (o app gera 16) continua em texto puro, porque cifrada não cabe na coluna.
- **Lista de itens:** em `saveDetailItems()`, de cada linha carregada com `loadDetailRows()` são gravadas as colunas da lista e, das que ela não mostra, só as que o código mudou: a chave cujo valor na linha é outro que não o de quando a tela abriu, e o que o `$each` atribui. As demais ficam como estão no banco, mesmo quando o código muda outra coluna da mesma linha.
- **Lista de itens:** linha nova, ou carregada sem `loadDetailRows()`, continua sendo gravada com todas as chaves que a linha traz. Para limitar as colunas nesse caso, use `only: [...]`.
- **Lista de itens:** os eventos `on-change`, `on-add`, `on-remove` e `on-totalize` saem em fila com as demais chamadas da tela: cada um espera o anterior responder e já recebe o estado que ele deixou. Com o Salvar em andamento, o evento espera o Salvar terminar.
- **Checklist:** com `saveChecklist()`, a ligação que continua marcada mantém a chave e as outras colunas. Quem contava com a recriação para zerá-las deve atribuir o valor no `$each`.
- **Lista de itens, Detail Form e Checklist:** as regras `exists` do `rules()` do Model da linha (ou da tabela de ligação) passam a valer também nas linhas e nas marcas, como já valiam no formulário principal. Se a tela oferece de propósito opções que essa regra não aceita (uma `:query` sem o filtro de unidade, por exemplo), ajuste a regra do Model. As demais regras (`required`, `unique`) continuam valendo só no formulário principal.
- **Verificação em duas etapas:** o usuário que errar o código 5 vezes seguidas passa a esperar até 15 minutos, mesmo com a senha correta; a mensagem na tela diz quanto falta. O bloqueio acaba sozinho. Para liberar uma conta antes do prazo, pelo código do app: `\App\Service\Iam\SecondFactorLockService::release($idDoUsuario, $endereco)`.

## [5.126.0] — 2026-10-07

### Novidades

- **Formulários:** o campo ganhou `autofocus`: o cursor começa nele quando a tela abre, sem escrever código (`<mad-input-field name="nome" autofocus />`). Vale um campo por tela, e um `$this->form->focus()` no código tem prioridade. Republique o projeto para usar.

## [5.125.0] — 2026-10-07

### Novidades

- **Formulários:** escolha em qual campo o cursor começa ao abrir a tela com `$this->form->focus('nome')` no código — um campo ao criar e outro ao editar, inclusive em cortina lateral e janela. Republique o projeto para usar.

## [5.124.0] — 2026-10-07

### Novidades

- **App gerado:** o app passa a usar o fuso horário escolhido nas Configurações do projeto, tanto nas datas e horas que grava e mostra quanto no banco de dados (PostgreSQL e MySQL). Sem fuso configurado, continua em UTC. Republique o projeto para aplicar.

## [5.123.0] — 2026-10-06

### Novidades

- **Formulários:** cada botão da barra de ações pode ficar à esquerda, no centro ou à direita, com `position="left"`, `"center"` ou `"right"` no `<mad-btn>`, no `<mad-btn-group>` e no `<mad-dropdown>`. Botão sem posição segue o alinhamento da barra. Republique o projeto para aplicar.

## [5.122.1] — 2026-10-06

### Correções

- **Segurança:** o cadastro público e o cadastro de usuários da unidade permitiam usar o login de outro usuário, inclusive o do administrador. Agora o login é único, sem diferenciar maiúsculas, e `admin` não pode ser escolhido no cadastro público. Republique o projeto para aplicar.
- **Segurança:** com o Licenciamento ligado, o administrador de uma unidade não vê nem altera mais a conta do administrador do sistema, e nome, e-mail, login e senha de quem também trabalha em outras unidades só o administrador do sistema altera. Republique o projeto para aplicar.
- **Segurança:** a Central de Comando, o acesso a todos os documentos e a entrada durante a manutenção passam a exigir o usuário `admin` do grupo Administrador, e não só o login. Republique o projeto para aplicar.

### Atenção

- **Usuários:** se o app já tiver usuários com o mesmo login, ao atualizar o mais antigo é mantido e os demais são renomeados (`login__dup2`, `__dup3`…) e desativados, com aviso no log. Confira a tela de usuários e reative quem for legítimo com outro login; os tokens MCP desses usuários precisam ser gerados de novo.

## [5.122.0] — 2026-10-06

### Novidades

- **Multi-empresa:** o administrador do app (usuário `admin` do grupo Administrador) pode passar a ver nas listagens, campos de seleção, filtros e painéis os registros de todas as empresas e unidades, sem trocar de empresa no topo. A opção vem desligada, não vale para o administrador de uma unidade nem com o Licenciamento ligado, e cadastro novo continua indo para a empresa ativa. Republique o projeto para aplicar.

## [5.121.0] — 2026-10-06

### Novidades

- **Temas:** o ícone do cabeçalho da página (e o divisor ao lado dele) pode ser ocultado em todas as telas pelo tema, na opção "Mostrar ícone do cabeçalho da página". Sem mexer nela, nada muda. Republique o projeto para aplicar.

## [5.120.0] — 2026-10-06

### Novidades

- **Listagem (grid):** o botão Exportar pode mostrar um texto ao lado do ícone com `export-label="Exportar"`; `export-label` sem valor usa "Exportar" no idioma do app. Sem a opção, continua só o ícone. Republique o projeto para aplicar.

## [5.119.3] — 2026-10-06

### Correções

- **Central de Comando:** o cartão "Debug Console" dizia "Debug ON" ao clicar em Alternar, mas nenhum painel de depuração aparecia nas telas: esse console foi descontinuado na versão 5. O cartão foi retirado para não confundir. Republique o projeto para aplicar.

## [5.119.2] — 2026-10-06

### Correções

- **Listagem (grid):** sair de um formulário aberto em página inteira pelo voltar do navegador levava a listagem de volta para a primeira página, e voltar de novo reabria a mesma listagem em vez de sair dela. Agora ela volta na mesma página, com a mesma ordem, busca e filtros; abrir pelo menu continua começando do zero. Um botão Voltar faz o mesmo com `:params="['_mad_return' => '']"`. Republique o projeto para aplicar.
- **Listagem (grid):** em listagens escritas à mão no código, salvar um formulário de página inteira (ou voltar dele) reabria a listagem na primeira página, e não na página em que o usuário estava. Agora volta na mesma página, como nas listagens geradas. Republique o projeto para aplicar.

## [5.119.1] — 2026-10-06

### Correções

- **Formulário:** um campo de lista vinda do banco (DB Combo, DB Radio…) que não conseguia carregar as opções aparecia vazio ou com as opções em branco, sem pista. Agora o motivo vai para o log do app e, com a depuração ligada, aparece no próprio campo. Republique o projeto para aplicar.

## [5.119.0] — 2026-10-06

### Novidades

- **Layout:** `<mad-drawer>` e `<mad-modal>` ganham `close-on-backdrop`: com `close-on-backdrop="false"`, o clique na área escurecida não fecha a janela, e o X e o Esc continuam funcionando.
- **Layout:** uma tela só de consulta aberta em cortina lateral ou janela pode voltar a fechar no clique fora com `protected static bool $closeOnBackdrop = true` na classe da tela.

### Correções

- **Formulário:** o formulário aberto em cortina lateral ou em janela fechava com qualquer clique fora dele e perdia o que foi digitado. Agora fecha só em Salvar, Voltar, no X ou no Esc. Republique o projeto para aplicar.
- **Detalhe:** o formulário do item do mestre-detalhe, aberto em cortina lateral ou em janela, também não fecha mais ao clicar fora. Republique o projeto para aplicar.
- **Layout:** selecionar o texto de um campo arrastando o mouse até fora da janela não a fecha mais, e `dismissible="false"` escrito sem `:` passa a ser respeitado. Republique o projeto para aplicar.

## [5.118.0] — 2026-10-05

### Novidades

- **Campos:** o `<mad-btn>` passa a aceitar `style` e outros atributos escritos na tag (`data-*`, `aria-*`, `x-*`, `onclick`, `tabindex`…). Antes eram ignorados sem aviso. Republique o projeto para aplicar.

### Correções

- **Detalhe:** na grade de itens editável, o combo que depende de outra coluna da linha ficava vazio e os totais ligados à grade não atualizavam. Republique o projeto para aplicar.
- **Detalhe:** com validação ao adicionar ou excluir item, o item não entrava nem saía da lista, sem aviso, quando ela ficava numa cortina lateral ou a validação mudava outros dados da tela. Republique o projeto para aplicar.
- **Detalhe:** comentários e blocos `@php` nos campos do item apareciam como "MAD__BLADE_…" no formulário do detalhe, e o código dos blocos não rodava. Republique o projeto para aplicar.
- **Detalhe:** valor que a tela preenchia numa linha da grade (ex.: o total copiado para a linha) aparecia zerado, e o que se digitava ali podia se perder ao salvar. Republique o projeto para aplicar.
- **Formulário:** quando uma ação ou a abertura de um formulário em janela falhava no servidor, a tela ficava esperando sem mostrar nada. Agora o erro aparece num aviso. Republique o projeto para aplicar.

## [5.117.11] — 2026-10-05

### Correções

- **Monitoramento (MadTrace):** a verificação automática de saúde do servidor era registrada como acesso no painel de Desempenho e esgotava a cota mensal de eventos em poucos dias, deixando de registrar os erros reais do app. Agora ela fica de fora. Republique o projeto para aplicar.

## [5.117.10] — 2026-10-05

### Correções

- **Calendário:** um calendário configurado só com o campo de data de início (sem data de fim) abria vazio, sem nenhum evento. Agora mostra os eventos no dia e na hora de início. Republique o projeto para aplicar.

## [5.117.9] — 2026-10-04

### Correções

- **Listagens:** no filtro avançado, o menu "Meus filtros" abria para cima e cobria o texto do painel. Agora abre para baixo quando há espaço na tela. Republique o projeto para aplicar.

## [5.117.8] — 2026-10-04

### Correções

- **Listagens:** o painel "Escolher colunas" cobria o próprio botão que o abriu e não fechava clicando nele de novo. Agora abre logo abaixo do botão, fecha pelo mesmo botão e tem um "×" para fechar. Republique o projeto para aplicar.

## [5.117.7] — 2026-10-04

### Correções

- **App gerado:** trocar de página ou baixar um arquivo enchia o console do navegador com "fragmento falhou … Failed to fetch" (notificações, mensagens e busca do cabeçalho), sem nada de errado de fato. Esses avisos falsos saíram; erros reais continuam aparecendo. Republique o projeto para aplicar.

## [5.117.6] — 2026-10-04

### Correções

- **Documentos (PDF):** num parágrafo do documento, um código como "OS-2026-0001" no fim da linha era quebrado no hífen ("OS-" numa linha e "2026-0001" na outra). Agora o código fica inteiro e a linha quebra antes dele. Republique o projeto para aplicar.

## [5.117.5] — 2026-10-04

### Correções

- **Componentes:** a linha do tempo (`<mad-timeline>`) passa a usar cores em hexadecimal (ex.: a cor cadastrada no tipo de atividade) no marcador de cada item. Antes só as cores prontas (sucesso, informação, aviso, perigo) funcionavam e as demais saíam cinza. Republique o projeto para aplicar.

## [5.117.4] — 2026-10-04

### Correções

- **Kanban:** o ícone do rodapé de texto do cartão (ex.: vendedor) aparecia grande, bem maior que o texto. Agora tem o mesmo tamanho dos outros ícones do cartão. Republique o projeto para aplicar.

## [5.117.3] — 2026-10-04

### Correções

- **Formulários:** o seletor de ícones mostrava "1739 icone s" no rodapé e outros textos sem acento. Agora mostra "1739 ícones", com todos os textos corretos e no idioma do usuário. Republique o projeto para aplicar.

## [5.117.2] — 2026-10-04

### Correções

- **App gerado:** a tela inicial do administrador ("Bem-vindo, …") mostrava textos sem acento, como "ALTERACOES HOJE", "NOTIFICACOES" e "Atalhos rapidos". Agora aparecem corretos e acompanham o idioma do usuário (português, português de Portugal, inglês e espanhol). Republique o projeto para aplicar.

## [5.117.1] — 2026-10-04

### Correções

- **Importação de dados:** ao importar uma planilha, a tela mostrava "Erro na importação" mesmo com os dados já gravados, e quem tentava de novo duplicava os registros. Agora mostra o resultado da importação, e uma falha ao registrar o histórico não vira mais erro na tela. Republique o projeto para aplicar.

## [5.117.0] — 2026-10-04

### Melhorias

- **Agente de IA:** o Chat IA do app passa a responder com o nome das pessoas em perguntas sobre vendedor, responsável ou quem criou o registro ("Ana Ribeiro", não "vendedor 3"). Ele vê só o nome dos usuários da unidade ou empresa atual; login, e-mail e senha continuam fora do alcance. Republique o projeto para aplicar.

## [5.116.5] — 2026-10-04

### Correções

- **Dashboards:** dashboard, Kanban ou calendário sem nenhum filtro declarado não mostram mais uma barra de filtros vazia, só com os botões Atualizar e Limpar. Republique o projeto para aplicar.

## [5.116.4] — 2026-10-04

### Correções

- **Formulários:** ao preencher o CNPJ com busca automática de endereço, o campo Cidade recarregava duas vezes e passava um instante em "Selecione..." antes de voltar com a cidade. Agora carrega uma vez só. Republique o projeto para aplicar.

## [5.116.3] — 2026-10-04

### Correções

- **Permissões:** com a ação Exportar negada no perfil, o botão de exportar da listagem passa a ficar apagado, com a dica "Sem permissão para exportar", igual às outras ações negadas. Antes ele parecia ativo e só os formatos dentro do menu ficavam desabilitados. Republique o projeto para aplicar.

## [5.116.2] — 2026-10-04

### Correções

- **Permissões:** quando o servidor recusa uma ação por falta de permissão no perfil, o app passa a mostrar um aviso "Sem permissão" em vez de um erro intitulado "Exceção", que parecia falha do sistema.

## [5.116.1] — 2026-10-04

### Correções

- **Kanban:** o badge de estado do cartão (nome e cor da etapa) não aparecia no app quando a etapa tinha nome composto, como "Status da OS", mesmo aparecendo no editor. Republique o projeto para aplicar.

## [5.116.0] — 2026-10-04

### Correções

- **Kanban:** a opção "Habilitar evento de ordenação" passa a funcionar: arraste o cabeçalho de uma coluna para mudar a ordem das etapas, e a nova ordem fica gravada. Antes a opção não fazia nada no app. Republique o projeto para aplicar.

## [5.115.8] — 2026-10-04

### Correções

- **Calendário:** na visão Mês do tema padrão, evento com horário aparecia como uma barra escura com o título ilegível. Agora mostra o ponto colorido, a hora e o título, como nas outras visões.

## [5.115.7] — 2026-10-04

### Correções

- **Listagens:** no PDF exportado, o `{FILTERS}` do cabeçalho passa a listar também os filtros aplicados pelo funil das colunas (ex.: "Tipo: Pessoa física"), com o mesmo texto do chip "Filtros aplicados". Antes o relatório saía filtrado sem dizer por quê.

## [5.115.6] — 2026-10-04

### Correções

- **Dashboards:** o filtro "Período mês/ano" não recortava nada numa tabela que só tem data (sem colunas de mês e ano), e os indicadores continuavam iguais ao escolher o mês. Agora ele recorta pela coluna de data da tela; sem nenhuma das duas, o app registra um aviso no log. Republique o projeto para aplicar.

## [5.115.5] — 2026-10-04

### Correções

- **Listagens:** com "Após salvar" atualizando a listagem sem recarregar, a linha nova aparecia mas o rodapé continuava com a contagem antiga (ex.: "1–9 de 9" com 10 linhas na tela). Agora o rodapé soma a linha nova. Republique o projeto para aplicar.

## [5.115.4] — 2026-10-04

### Correções

- **Formulários:** num detalhe (`<mad-detail-form>`), a coluna calculada (`evaluate`) mostrava R$ 0,00 em todas as linhas que vieram do banco ao abrir o registro para edição, e o total do rodapé também. Agora as linhas existentes já chegam calculadas. Republique o projeto para aplicar.

## [5.115.3] — 2026-10-04

### Correções

- **Listagens:** na barra de filtros, uma lista de opções sem o texto "Todos" passava a filtrar sozinha pelo primeiro valor quando outro filtro era aplicado, e a etiqueta mostrava o valor técnico (ex.: "Tipo: execucao"). Agora a lista começa em "Todos" e a etiqueta mostra o nome da opção. Republique o projeto para aplicar.

## [5.115.2] — 2026-10-04

### Correções

- **Documentos (PDF):** o cabeçalho e o rodapé do documento apareciam em uma página só (o rodapé, por exemplo, só na última). Agora se repetem em todas as páginas. Republique o projeto para aplicar.

## [5.115.1] — 2026-10-04

### Correções

- **Copilot IA:** ao responder um ranking (ex.: "Em seguida: vendedor 5…"), o assistente às vezes pedia desculpas ("Você tem razão — vou executar agora…") e fazia uma consulta que ninguém pediu. Agora a resposta termina normalmente. Republique o projeto para aplicar.

## [5.115.0] — 2026-10-04

### Correções

- **Listagens:** sem "Título da exportação", o arquivo exportado (CSV, Excel, PDF) e o cabeçalho do PDF saíam com o nome técnico da tela (ex.: `EquipamentoList`). Agora usam o título da tela (ex.: "Equipamentos"). Republique o projeto para aplicar.

## [5.114.1] — 2026-10-03

### Melhorias

- **Assistente de IA:** com modelos Claude pelo OpenRouter, o assistente passa a reaproveitar o cache entre as mensagens da conversa: a partir da segunda mensagem cada resposta custa de 5 a 7 vezes menos. Republique o projeto para aplicar.

## [5.114.0] — 2026-10-02

### Atenção

- **Dependências:** o framework passa a usar o Laravel AI 1.0 e o Laravel MCP 1.0. Republique o projeto para atualizar. Quem atualiza as dependências do app à mão precisa subir `laravel/ai` e `laravel/mcp` para `^1.0.1` no `composer.json`.

### Melhorias

- **MCP:** o servidor MCP do app aceita clientes na versão mais nova do protocolo e continua atendendo os clientes antigos.
- **Assistente de IA:** o consumo de tokens com Anthropic passa a incluir os tokens lidos do cache do prompt, como já acontecia com OpenRouter, e os tokens de raciocínio passam a ser registrados.

## [5.113.0] — 2026-10-02

### Novidades

- **Formulário:** a seção ganhou `no-header`, que esconde ícone, título e linha mesmo com título preenchido. Útil quando o formulário abre em gaveta, que já mostra o título da tela na barra de cima. Republique o projeto para aplicar.

## [5.112.1] — 2026-10-02

### Melhorias

- **Temas:** os ajustes de altura do tema passam a valer também para formulários abertos em gaveta: a barra de título da gaveta e o cabeçalho das seções com ícone ficam mais baixos com a densidade compacta. Quem não ajustar continua com as medidas de antes. Republique o projeto para aplicar.

## [5.112.0] — 2026-10-02

### Novidades

- **Temas:** a altura do cabeçalho da página, do cabeçalho e do rodapé dos cards e da barra acima das colunas da listagem agora pode ser ajustada no tema, para telas mais compactas. Quem não ajustar continua com as medidas de antes. Republique o projeto para aplicar.

### Correções

- **Listagens:** a barra acima das colunas aparecia vazia, sem nenhum botão, para perfis sem permissão de exportar ou quando nenhuma coluna podia ser ocultada. Agora ela só aparece quando tem algo dentro. Republique o projeto para aplicar.

## [5.111.3] — 2026-10-02

### Correções

- **Temas:** um tema configurado como Claro abria escuro quando o computador do usuário estava em modo escuro. Agora o app abre no modo escolhido no tema, e a troca feita no botão de sol/lua continua valendo. Republique o projeto para aplicar.

## [5.111.2] — 2026-10-02

### Correções

- **Formulários:** campos numérico, de número, de tags e de seleção saíam com altura ou cantos diferentes dos campos de texto; agora seguem o mesmo padrão, e o de número respeita o alinhamento escolhido. Republique o projeto para aplicar.
- **Formulários:** em cards lado a lado, o rodapé do card com menos conteúdo não descia até o fundo e ficava desalinhado do vizinho. Republique o projeto para aplicar.

## [5.111.1] — 2026-10-02

### Correções

- **Listagens:** com os botões de ação à esquerda, que é o padrão das listagens geradas, o botão do seletor de colunas não aparecia. Agora ele fica no cabeçalho da coluna de ações, dos dois lados. Republique o projeto para aplicar.

## [5.111.0] — 2026-10-02

### Novidades

- **Listagens:** nova opção `not-hideable` no `<mad-col>`: a coluna fica sempre visível e sai do seletor de colunas. Se alguém já tinha escondido essa coluna pelo seletor, ela volta a aparecer.

## [5.110.0] — 2026-10-02

### Novidades

- **Listagens:** nova opção `hide-below` no `<mad-col>`: a coluna some quando a tela é mais estreita que a largura informada, em pixels (ex.: `hide-below="768"` esconde no celular). Volta ao alargar a tela, e a exportação continua levando a coluna.

## [5.109.0] — 2026-10-01

### Novidades

- **Calendário:** novo atributo `event-form` no `<mad-calendar>` para ligar o formulário dos eventos. Clicar num evento abre a edição, clicar num horário vazio abre um evento novo com a data e a hora preenchidas, e a barra do calendário ganha o botão "Novo". Quando o formulário fecha, o calendário recarrega os eventos sem sair da semana em que você está.

### Correções

- **Calendário:** os botões da barra (anterior, próximo, Hoje, Dia, Semana, Mês e Lista) passam a usar a cor principal do tema, e as setas de anterior e próximo voltam a aparecer. Antes os botões saíam azuis e as setas apareciam como quadrados vazios. Republique o projeto para aplicar.
- **Calendário:** a duração de slot de 1 hora, que é o padrão, aparecia no app com divisões de 30 minutos. Agora o app mostra a mesma duração do editor. Republique o projeto para aplicar.

## [5.108.1] — 2026-10-01

### Correções

- **Listagens:** filtro marcado como obrigatório agora é respeitado. Buscar com Início preenchido e Fim vazio aponta o erro no campo e não filtra só por uma das datas; a listagem abre vazia e só busca com os obrigatórios preenchidos. Republique o projeto para aplicar.
- **Listagens:** campo de filtro escrito colado na abertura do bloco (`<mad-grid-filters style="form"><mad-date-field … />`, na mesma linha) sumia da tela. Agora aparece normalmente.
- **Reatividade (MadWire):** erro de validação não tratado numa ação passa a aparecer no campo, como no formulário, em vez da janela de erro.

## [5.108.0] — 2026-10-01

### Novidades

- **Listagens:** nova opção `row-click` no `<mad-grid>`: clicar em qualquer ponto da linha (ou do cartão) executa a primeira ação dela, como o "clique padrão" do MadBuilder 4. A ação de excluir nunca é disparada assim, e botões, links e campos da linha continuam com o próprio clique.

## [5.107.0] — 2026-09-30

### Novidades

- **Código aberto:** o Mad Framework passa a ter o código aberto, sob licença MIT, em `github.com/madbuilder-dev/mad-framework`, e é publicado no Packagist como `madbuilder/framework`.

### Correções

- **App gerado:** em telas importadas do legado, textos com letras acentuadas pouco comuns (como Ł, ħ e ı) podiam sair com caracteres trocados, e texto gravado em ISO-8859-1 perdia os acentos ao ser convertido. Republique o projeto para aplicar.

### Atenção

- **Composer:** o pacote agora se chama `madbuilder/framework`. Projetos gerados pelo MadBuilder continuam instalando sem mudança; se você edita o `composer.json` do projeto à mão, troque `"mad/framework"` por `"madbuilder/framework"` antes de rodar `composer update`.

## [5.106.0] — 2026-09-30

### Novidades

- **Multi-unidade:** novo modo em que o usuário vê os registros de todas as unidades a que tem acesso, em listagens, campos de seleção, filtros e dashboards, sem precisar trocar de unidade. Os cadastros novos continuam indo para a unidade ativa. Ligue a opção Ver todas as unidades do usuário no painel Tenancy & Banco e republique o projeto.

### Correções

- **Multi-unidade:** um formulário conseguia gravar um registro numa unidade a que o usuário não tem acesso. Agora a gravação é recusada com a mensagem "Você não tem acesso à unidade escolhida". Republique o projeto para aplicar.

## [5.105.0] — 2026-09-29

### Correções

- **Tela de login:** a imagem de fundo definida no tema não aparecia em nenhuma variante. Agora cobre a página inteira nas variantes 1 e 5, o painel da marca na 2 e a coluna da imagem nas 3 e 4, no lugar da foto e do padrão cinza de exemplo. Republique o projeto para aplicar.
- **Tela de login:** o "Logo detalhe" do tema passa a aparecer no painel da marca da variante 2, e o "Logo título detalhe" vira o ícone da marca quando o tema não tem logo grande. Republique o projeto para aplicar.
- **Tela de login:** textos do tema com ponto, como `acme.com.br`, eram tratados como chave de tradução e trocados pelo texto padrão. Agora aparecem como foram digitados. Republique o projeto para aplicar.
- **Temas:** depois de republicar com outras cores, o navegador podia continuar mostrando as cores antigas do tema até limpar o cache. Republique o projeto para aplicar.

## [5.104.4] — 2026-09-29

### Correções

- **Campos:** a opção `strip-mask` do `<mad-input-field>`, `<mad-cep-field>` e `<mad-cnpj-field>` não tinha efeito, e o CPF, o CEP e o CNPJ eram gravados com a pontuação da máscara. Agora são gravados só com números e letras, e a validação confere esse mesmo valor. Republique o projeto para aplicar.
- **Campos:** num `<mad-detail-form>`, um campo com `strip-mask` também passa a gravar as linhas sem a máscara. Republique o projeto para aplicar.
- **Campos:** ao abrir um registro para edição, o CEP e o CNPJ gravados sem máscara aparecem formatados no campo. Republique o projeto para aplicar.

### Atenção

- **Campos:** registros salvos antes desta versão em campos com `strip-mask` continuam com a pontuação no banco e passam a ser gravados sem ela quando forem editados e salvos. Regras de validação escritas para o valor com máscara (por exemplo `size:14` num CPF) precisam considerar o valor sem ela. Para exibir o valor formatado na listagem, use `transform="cpf"`, `transform="cnpj"` ou `transform="cep"` na coluna.

## [5.104.3] — 2026-09-29

### Correções

- **Formulários:** um campo único opcional, como CPF, deixado em branco num segundo cadastro dava erro de banco "Duplicate entry" ao salvar. Agora o campo vazio é gravado como vazio de verdade, e vários registros sem CPF convivem. Republique o projeto para aplicar.
- **Formulários:** quando o banco recusa um valor repetido num campo único, o formulário mostra "O campo CPF já está sendo utilizado." no próprio campo, em vez do erro técnico do banco num diálogo. Republique o projeto para aplicar.
- **Formulários:** as mensagens de validação usam o nome do campo como aparece na tela mesmo quando a tela não envia os nomes, em vez do nome da coluna. Republique o projeto para aplicar.

## [5.104.2] — 2026-09-29

### Correções

- **Formulários:** ao preencher o endereço pelo CEP, a UF era preenchida mas o município ficava vazio. Agora os dois chegam preenchidos. Republique o projeto para aplicar.
- **Campos:** um valor definido pelo código da tela num campo de seleção ficava gravado, mas o campo continuava mostrando "Selecione...". Agora a opção escolhida aparece. Republique o projeto para aplicar.

## [5.104.1] — 2026-09-29

### Correções

- **Menu:** no tema ERP, com o menu lateral recolhido, o botão de expandir sumia assim que uma tela era aberta em aba e só voltava depois de fechar todas as abas. Agora ele fica sempre visível ao lado das abas. Republique o projeto para aplicar.

## [5.104.0] — 2026-09-29

### Novidades

- **Campos:** o label de qualquer campo de formulário pode ter cor, tamanho, peso e itálico próprios: `label-color="#1E55E8"`, `label-size="14"`, `label-weight="normal|bold"` e `label-italic`.
- **Campos:** os campos de digitação e seleção podem ser destacados com cor de fundo, cor do texto, negrito e itálico: `input-bg`, `input-color`, `input-weight="bold"` e `input-italic`. O fundo vale também em campo somente leitura e no tema escuro; sem `input-color`, o texto fica escuro ou claro conforme o fundo.
- **Formulários:** `<mad-form label-color="…" label-weight="…">` aplica o estilo do label a todos os campos do formulário de uma vez. Um campo com estilo próprio continua mandando no dele.

## [5.103.2] — 2026-09-29

### Correções

- **Listagens:** em listagem que exige filtro, clicar em Buscar sem preencher nada trocava a lupa por um funil laranja e deixava a mensagem em marrom, fora das cores do tema. Agora o ícone e a mensagem continuam nas cores do tema. Republique o projeto para aplicar.

## [5.103.1] — 2026-09-29

### Correções

- **Busca global:** com as abas ligadas, escolher uma tela ou um registro na busca "Buscar em tudo" (Ctrl K) recarregava o sistema e fechava todas as abas abertas. Agora a tela abre numa aba nova, ou volta para a aba em que já está aberta. Republique o projeto para aplicar.

## [5.103.0] — 2026-09-29

### Novidades

- **Listagens:** o PDF exportado pode sair em retrato ou paisagem. A orientação vem da página ou do projeto (`"orientation"` no `exportPdfBands()` ou no `pdf-export.json`); sem configuração continua em paisagem.
- **Listagens:** a linha abaixo do cabeçalho padrão do PDF aceita outra cor ou pode ser removida (`palette.headerRule`, com uma cor ou `none`), na página ou no projeto.

### Correções

- **Listagens:** o PDF exportado deixava um espaço em branco entre o cabeçalho padrão e a tabela, e o título ficava colado na borda do papel. Republique o projeto para aplicar.

## [5.102.1] — 2026-09-29

### Correções

- **Chat interno:** a janela de conversas abria sozinha ao entrar no sistema e a cada recarga da página. Agora ela começa fechada e abre pelo ícone de conversas do topo ou ao clicar no aviso de mensagem nova. Republique o projeto para aplicar.

## [5.102.0] — 2026-09-29

### Novidades

- **Filtros:** os filtros da listagem e do painel aceitam `apply-label` e `clear-label` para trocar o texto de "Aplicar" e "Limpar tudo" (por exemplo, `apply-label="Buscar"`), e `no-refresh` para esconder "Atualizar".
- **Filtros:** no estilo Formulário, `no-header` tira a linha com ícone e título "Filtros", deixando só os campos e os botões.

### Melhorias

- **Filtros:** o estilo Formulário deixou de sobrar espaço vazio entre os botões e a listagem.

### Correções

- **Listagens:** com a exportação desligada (`no-export`), o app só escondia o botão; uma chamada direta ainda exportava os dados. Agora a exportação é recusada. Republique o projeto para aplicar.
- **Filtros:** o título dos filtros configurado como texto traduzível não aparecia; a tela mostrava sempre "Filtros". Republique o projeto para aplicar.

## [5.101.1] — 2026-09-29

### Correções

- **Banco de dados:** em apps publicados no MadCloud com PostgreSQL, salvar ou filtrar um campo sim/não (coluna booleana) falhava com "column is of type boolean but expression is of type integer", embora funcionasse no Teste Online. Republique o projeto para aplicar.

## [5.101.0] — 2026-09-29

### Novidades

- **Campos:** `<mad-select-field>` ganha a opção `multiple`: a lista vira caixas de seleção e o campo guarda vários itens. A propriedade da tela precisa ser uma lista (array).
- **Filtros:** nos filtros do painel e da listagem, um select com `multiple` mostra os registros de qualquer item marcado. O filtro exibe os nomes escolhidos (ou "3 selecionados") e aceita a lista na URL, como `?status=A,F`.

### Correções

- **Filtros:** no filtro do painel, escolher um item na lista de um campo de seleção podia fechar a janela do filtro antes de aplicar. Republique o projeto para aplicar.

## [5.100.2] — 2026-09-28

### Correções

- **Campos:** no Safari, clicar num campo de moeda já preenchido não selecionava o valor, e o que se digitava era somado a ele (1.234,50 virava 12.345,09). O mesmo acontecia nas células de valor editáveis de listagens, detalhes e planilhas, e no campo de código de verificação. Agora o valor é selecionado ao clicar, como no Chrome. Republique o projeto para aplicar.

## [5.100.1] — 2026-09-28

### Correções

- **Campos:** no `<mad-money-field>`, clicar antes do número e digitar misturava os dígitos com o valor que já estava no campo (digitar 50012 mostrava 500.000,12). Acontecia sempre com o campo alinhado à direita. Agora o dígito entra sempre pela direita, como numa calculadora. Republique o projeto para aplicar.

## [5.100.0] — 2026-09-28

### Novidades

- **Campos:** `<mad-numeric-field>`, `<mad-money-field>` e `<mad-number-field>` ganham `align` (`left`, `center` ou `right`) para alinhar o valor digitado, por exemplo valores à direita. Sem a opção, o campo continua alinhado à esquerda.

## [5.99.0] — 2026-09-28

### Novidades

- **Listagens:** ao voltar de um formulário aberto em página inteira, a listagem reabre na mesma página, com a mesma ordenação, busca e filtros, e a linha salva aparece destacada. Abrir a listagem pelo menu continua começando do início. No código: `->redirect('ClienteList', ['_mad_return' => $this->recordId])`. Republique o projeto para aplicar.

### Melhorias

- **Listagens:** depois de salvar num formulário em gaveta, a linha atualizada rola até ficar visível na listagem.

## [5.98.2] — 2026-09-28

### Correções

- **Formulário:** uma seção sem título deixava uma faixa vazia com uma linha no topo e empurrava os campos para baixo. Agora a seção sem título, subtítulo nem ícone aparece só com os campos. Republique o projeto para aplicar.

## [5.98.1] — 2026-09-28

### Correções

- **Copilot IA:** com o Mad Coding Plan, a resposta às vezes parava logo depois da consulta, só com um aviso como "Agora listo as OS atrasadas…" na tela. Agora o Copilot tenta de novo e, se não conseguir, avisa. Republique o projeto para aplicar.
- **Copilot IA:** uma resposta completa que terminava com algo "ainda" em aberto ou "falta de peça" fazia o Copilot emendar frases como "Você está certo — fechei o turno errado". Isso não acontece mais. Republique o projeto para aplicar.

## [5.98.0] — 2026-09-28

### Novidades

- **Copilot IA:** passa a respeitar o perfil do usuário: responde só sobre as tabelas que o MCP do projeto libera para os perfis dele (Studio › MCP › Permissões), com as colunas e os registros que cada perfil pode ver. Pedido fora do acesso recebe "Você não tem acesso a …". Republique o projeto para aplicar.
- **Meus Dashboards:** um painel compartilhado mostra a cada pessoa só o que o perfil dela alcança; o widget de uma tabela que ela não acessa aparece com o aviso de acesso, sem os dados.

### Correções

- **Copilot IA:** consultas do assistente liam tabelas, colunas escondidas e registros de outros usuários ou de outras unidades que o perfil não acessava; e-mails e outros dados marcados como pessoais apareciam por inteiro. Agora seguem as mesmas regras do MCP. Republique o projeto para aplicar.
- **Copilot IA:** conversas do Copilot de outros usuários e mensagens do chat interno não podem mais ser consultadas pelo assistente.
- **MCP:** as permissões marcadas por perfil no Studio não valiam no app, e as tools publicadas não apareciam para ninguém. Agora cada perfil usa exatamente as tools liberadas para ele.
- **Logs:** o log SQL opcional gravava o hash da senha ao trocá-la e o segredo do 2FA ao ativá-lo. Agora essas instruções não são gravadas, e senhas, tokens e chaves de outras tabelas aparecem mascarados. Republique o projeto para aplicar.

### Atenção

- **MCP:** projetos com MCP já publicado precisam publicar o MCP de novo (Studio › MCP › Publicar) e republicar o projeto para que as permissões de cada perfil passem a valer no app.
- **Copilot IA:** em projeto sem MCP publicado, o assistente passa a responder só ao perfil Admin; os demais perfis recebem o aviso de que não têm acesso aos dados. Para liberá-los, configure Studio › MCP (Entidades e Permissões), publique e republique o projeto; células em "herda" não liberam nada.
- **MCP:** a exclusão por tool deixa de exigir o perfil administrador: vale o que estiver marcado para o perfil em Studio › MCP › Permissões. Confira os perfis que têm "del_" liberado.

## [5.97.0] — 2026-09-28

### Novidades

- **Site público:** páginas do site podem receber formulários do visitante (pedido, orçamento, agendamento) quando a página declara que aceita envio; antes o envio dava erro 405. O formulário precisa de `@csrf` e há limite de envios por visitante.

### Correções

- **Listagem (grid):** filtro com opções que não são valores da coluna, como faixas de estoque ("baixo", "zerado"), não esvazia mais a lista. Republique o projeto para aplicar.
- **Campos:** listas de opções escritas como `[['value' => …, 'label' => …]]` deixam de aparecer vazias nos campos de escolha. Republique o projeto para aplicar.

## [5.96.21] — 2026-09-28

### Correções

- **Logs:** o registro de requisições guardava senhas e cookies em texto. Agora esses valores são mascarados. Republique o projeto para aplicar.

### Atenção

- **Logs:** registros de requisição gravados antes desta versão podem conter senhas e cookies. A tela Logs › Log de request não tem opção de limpeza: apague os registros antigos direto no banco do app (tabela `mad_log_request`).

## [5.96.20] — 2026-09-28

### Correções

- **Copilot IA:** o assistente conseguia consultar tabelas internas com senhas e tokens. Agora essas tabelas são protegidas. Republique o projeto para aplicar.

## [5.96.19] — 2026-09-28

### Correções

- **Listagens:** os filtros aplicados mostravam datas e valores como "a partir de 2026-01-01" e "5000". Agora aparecem no formato da tela, como "a partir de 01/01/2026" e "5.000,00", também no Filtro avançado. Republique o projeto para aplicar.
- **Formulários:** a consulta de CEP e CNPJ apagava o número, o complemento ou outro campo já digitado quando o serviço não trazia aquele dado. Agora o que você digitou é mantido. Republique o projeto para aplicar.
- **Permissões:** com "Ações sem permissão" em "Desabilitados, com dica", a dica "Sem permissão para …" não aparecia. Agora aparece ao passar o mouse, ao focar pelo teclado e ao tocar no botão. Republique o projeto para aplicar.

## [5.96.18] — 2026-09-28

### Correções

- **PDV:** o cupom impresso saía com "Venda nº undefined" e a data em formato técnico. Agora mostra o número da venda e a data e a hora no formato brasileiro, no horário da loja. Republique o projeto para aplicar.

## [5.96.17] — 2026-09-28

### Correções

- **Site público:** o menu do topo quebrava em duas linhas, com a marca de um lado e os links embaixo, e a caixa "Li e aceito os termos" do cadastro aparecia como uma barra da largura do formulário. Agora o menu fica numa linha só e a caixa aparece ao lado do texto. Republique o projeto para aplicar.

## [5.96.16] — 2026-09-28

### Correções

- **Gantt:** a dica que aparece ao passar o mouse numa tarefa mostrava "CRITICAL" e "MILESTONE" em inglês. Agora aparece no idioma do app ("Crítica", "Marco"). Republique o projeto para aplicar.

## [5.96.15] — 2026-09-28

### Correções

- **Várias unidades:** códigos únicos, como nº da OS, código de status, SKU e matrícula, eram cobrados entre todas as unidades: uma unidade não conseguia usar um código que outra já usava, e o aviso "já está sendo utilizado" revelava o que existia em outro cliente. Agora o código é único dentro de cada unidade. Republique o projeto para aplicar.
- **Várias unidades:** formulários e a API aceitavam, num campo de referência, um registro de outra unidade. Agora recusam. Republique o projeto para aplicar.
- **Combos e buscas:** a busca de um combo podia ser reaproveitada em outro campo, ou por outro usuário, para listar registros fora do filtro da tela. Agora cada busca vale só para o campo e o usuário que a receberam. Republique o projeto para aplicar.

## [5.96.14] — 2026-09-28

### Correções

- **Copilot IA:** o cabeçalho do assistente mostrava "mad_framework" no lugar do nome do sistema. Agora mostra o nome do app, o mesmo da aba do navegador, e a Central de Comando também chama o sistema pelo nome. Republique o projeto para aplicar.
- **Copilot IA:** entrar com o mesmo usuário em outro navegador ou aparelho desconectava o Copilot da primeira sessão ("Erro de conexão"). Agora cada sessão tem o próprio acesso, e "Sair" encerra só o da sessão que saiu. Republique o projeto para aplicar.

## [5.96.13] — 2026-09-28

### Correções

- **Documentos (PDF):** no PDF do app, a faixa de cabeçalho cobria o começo do conteúdo da página, e a de rodapé cobria o fim. Agora a página reserva o espaço de cada faixa, como na prévia do editor. Se você colocou espaço extra para compensar, pode removê-lo. Republique o projeto para aplicar.

## [5.96.12] — 2026-09-28

### Correções

- **Aprovações:** na Fila de Aprovação, as datas apareciam como "2026-09-27T23:15:00.000000Z" e o rodapé continuava "1–1 de 1" depois que a última pendência saía da lista. Agora a data aparece como 27/09/2026 23:15 e o rodapé acompanha a lista. Republique o projeto para aplicar.
- **Listagens:** colunas de data sem formato mostravam o valor técnico "2026-09-27T23:15:00.000000Z", na tela e na planilha exportada. Agora mostram data e hora legíveis no fuso do app. Republique o projeto para aplicar.
- **Traduções:** os rótulos dos selos, como o "Sim"/"Não" da coluna Ativo, ficavam em português no app traduzido. Agora aparecem no idioma de quem usa o app. Republique o projeto para aplicar.

## [5.96.11] — 2026-09-28

### Correções

- **Login:** quem entrava sem "Tela inicial" no cadastro, como o usuário convidado pelo administrador da unidade ou a conta criada pelo cadastro do site, caía numa página em branco. Agora abre a primeira tela do menu que a pessoa pode acessar; sem nenhuma, aparece uma página de boas-vindas explicando o que fazer. Republique o projeto para aplicar.

## [5.96.10] — 2026-09-28

### Correções

- **Copilot IA:** perguntas sobre os dados do sistema, como "Quais OS estão atrasadas?", passam a ser respondidas consultando o banco, sem precisar pedir. Antes o assistente recusava ou respondia com outra pergunta. Republique o projeto para aplicar.
- **Copilot IA:** ao comentar um resultado, o assistente citava ordens de serviço, clientes, técnicos e números que não existem. Agora comenta só o que a consulta trouxe. Republique o projeto para aplicar.
- **Copilot IA:** sem o manifesto do projeto, o assistente se apresentava como o "MiniERP de demonstração" e ignorava as tabelas do sistema. Agora trabalha com as tabelas do próprio sistema. Republique o projeto para aplicar.
- **Copilot IA:** valores de indicadores e widgets saíam em formatos como "R$ 0.02 mi". Agora saem no formato brasileiro, como R$ 20.884,00. Republique o projeto para aplicar.
- **Copilot IA:** "hoje", "este mês" e "mês passado" usavam uma data errada. Agora seguem a data e o fuso do sistema, e widgets salvos com esses períodos continuam certos nos dias seguintes. Republique o projeto para aplicar.
- **Copilot IA:** uma consulta sem resultado fazia o assistente tentar várias vezes e parar sem resposta. Agora ele responde que não há registros. Republique o projeto para aplicar.

## [5.96.9] — 2026-09-28

### Correções

- **Instalação:** abrir o projeto baixado antes de instalar mostrava "Server Error". Agora qualquer página leva ao instalador (`/install`), e o projeto traz um `LEIA-ME.md` com os passos. Baixe o projeto de novo para aplicar.
- **App gerado:** rodando com `php artisan serve`, cada página aberta sem parâmetros na URL mostrava `Undefined array key "QUERY_STRING"` no terminal e ficava fora do log de requisições. Agora é registrada normalmente. Republique o projeto para aplicar.
- **Instalação:** o projeto dizia aceitar PHP 8.3, mas precisa de PHP 8.4.1 ou superior (no 8.3 as páginas davam erro). O requisito agora bate com o guia de instalação.

## [5.96.8] — 2026-09-28

### Correções

- **Site público:** campos a mais do formulário de contato, como "Tipo de serviço", eram descartados sem aviso. Agora aparecem em "Outras informações" na ficha do contato (Administração › Site › Contatos) e no aviso por e-mail. Republique o projeto para aplicar.

## [5.96.7] — 2026-09-27

### Correções

- **Kanban:** arrastar um card falhava com erro de coluna "ordem" em quadros cuja tabela não tem essa coluna, e os contadores das colunas ficavam errados. Agora o card muda de etapa normalmente. Republique o projeto para aplicar.
- **Kanban:** quadros cuja tabela de etapas tem a chave com outro nome (ex.: `codigo`) mostravam as colunas vazias. Agora os cards aparecem e podem ser arrastados. Republique o projeto para aplicar.
- **Kanban:** um erro ao mover card mostrava a mensagem técnica do banco para o usuário. Agora mostra um aviso amigável. Republique o projeto para aplicar.
- **Listagens, formulários, agenda e Gantt:** um erro do banco ao excluir ou salvar aparecia com a mensagem técnica, incluindo o caminho do arquivo do banco. Agora aparece um aviso amigável. Republique o projeto para aplicar.

## [5.96.6] — 2026-09-27

### Correções

- **Sistemas com várias unidades:** opções de filtro, nomes nas listagens, painéis, histórico de alterações, conciliação e o assistente de IA podiam mostrar dados de outras unidades. Agora cada unidade vê só os próprios dados. Republique o projeto para aplicar.

### Atenção

- **Assistente de IA:** em sistemas com várias unidades, alguns widgets criados pelo assistente podem passar a mostrar um aviso em vez dos números. Peça ao assistente para recriá-los.

## [5.96.5] — 2026-09-27

### Correções

- **Dashboard:** em sistemas com várias unidades, os gráficos e as tabelas dinâmicas do painel somavam registros de outras unidades. Agora cada unidade vê só os próprios números, e registros excluídos deixam de contar. Republique o projeto para aplicar.
- **Kanban:** em sistemas com várias unidades, o número e o total no topo de cada coluna somavam os cards das outras unidades até você arrastar um card. Agora batem com os cards da coluna. Republique o projeto para aplicar.

## [5.96.4] — 2026-09-27

### Correções

- **Listagem (grid):** o filtro "Busca no banco" (na coluna e no filtro avançado) e a busca da edição direto na célula não encontravam nada e sempre mostravam "Nenhum registro encontrado". Agora buscam normalmente. Republique o projeto para aplicar.
- **Listagem (grid):** a lista de opções aberta dentro do filtro de coluna ficava por baixo da janela do filtro, e a primeira opção não podia ser clicada. Agora ela abre por cima. Republique o projeto para aplicar.
- **Listagem (grid):** em projetos com banco SQLite, os filtros de período deixavam de fora o dia inicial em colunas de data: "a partir de 01/01/2026" não trazia o cadastro de 01/01/2026, e "Hoje" vinha vazio. Agora o primeiro e o último dia entram. Republique o projeto para aplicar.
- **Gantt:** salvar uma tarefa na gaveta não atualizava a barra no cronograma até recarregar a tela. Agora a barra muda na hora. Republique o projeto para aplicar.
- **Campos:** no celular, o campo de assinatura abria sozinho em tela cheia ao carregar o formulário, até o de uma gaveta fechada. Agora mostra "Clique para assinar" e abre em tela cheia só quando você toca nele. Republique o projeto para aplicar.

## [5.96.3] — 2026-09-26

### Melhorias

- **Listagem (grid):** os ícones de ordenar e de filtrar ficam junto do título da coluna. Em colunas alinhadas à direita, como valores, eles não aparecem mais do outro lado do cabeçalho. Republique o projeto para aplicar.

## [5.96.2] — 2026-09-26

### Correções

- **Listagem (grid):** o botão de excluir definido com `variant="danger"`, o padrão das listagens geradas, voltou a aparecer em vermelho. Republique o projeto para aplicar.
- **Formulário:** o botão com `close-drawer` sem valor, como o "Cancelar", não fazia nada; agora fecha a gaveta ou o modal onde está, e botões que abrem outra tela de dentro de uma gaveta também a fecham. Republique o projeto para aplicar.
- **Rotas:** redirecionar uma ação para um endereço pronto, em vez do nome de uma tela, abria uma página inexistente; agora navega para o endereço. Republique o projeto para aplicar.

## [5.96.1] — 2026-09-25

### Melhorias

- **Listagem (grid):** o limite de linhas do PDF acompanha a memória disponível no servidor: cerca de 10 mil linhas no MadCloud e várias dezenas de milhares em servidores com mais memória. Republique o projeto para aplicar.

## [5.96.0] — 2026-09-25

### Melhorias

- **Listagem (grid):** exportar para PDF ficou dezenas de vezes mais rápido e usa muito menos memória: mil linhas saem em menos de um segundo e 10 mil em poucos segundos, com o mesmo visual de antes. Republique o projeto para aplicar.

### Atenção

- **Listagem (grid):** o PDF passa a ter um limite de linhas. Acima dele, a tela avisa e sugere exportar para Excel ou CSV, que não têm limite.

## [5.95.0] — 2026-09-25

### Melhorias

- **Listagem (grid):** exportar para Excel e CSV ficou muito mais rápido e leve: 100 mil linhas saem em poucos segundos, sem estourar a memória do servidor. Com quebra, os grupos saem em ordem crescente da chave do grupo. Republique o projeto para aplicar.

### Atenção

- **Listagem (grid):** a exportação para Excel usa uma biblioteca nova. Sistemas atualizados só pela Central de Comando mostram um aviso ao exportar para Excel até o projeto ser republicado.
- **Projeto:** o framework não traz mais a biblioteca `phpoffice/phpspreadsheet`. Se o código do seu projeto usa essa biblioteca, adicione o pacote ao projeto antes de republicar.

## [5.94.1] — 2026-09-25

### Correções

- **Listagem (grid):** um texto com ponto, como o documento `4555.5555`, saía no Excel como número e aparecia `4555,5555`. Agora sai igual à tela; colunas numéricas do banco continuam somáveis. Republique o projeto para aplicar.

## [5.94.0] — 2026-09-25

### Novidades

- **Listagem (grid):** filtro avançado — o usuário do sistema monta o próprio filtro escolhendo coluna, operador e valor, combina as condições com "todas" ou "qualquer uma" e vê quantos registros vai trazer antes de aplicar. Ligue na grade com `<mad-custom-filters>` ou pelo painel "Filtro avançado" do editor.
- **Listagem (grid):** filtros salvos por usuário, com opção de compartilhar com a equipe e de abrir a tela já filtrada.
- **Listagem (grid):** períodos prontos para datas (hoje, este mês, últimos 30 dias e outros), recalculados a cada uso, inclusive em filtros salvos. Republique o projeto para aplicar.

### Melhorias

- **Listagem (grid):** o filtro de coluna passa a funcionar em colunas de relação com dois ou três níveis, como `{cidade->estado->nome}`, que antes eram ignoradas.

## [5.93.1] — 2026-09-25

### Correções

- **Segurança:** um usuário logado podia forjar o envio de uma tela para liberar a edição de colunas bloqueadas numa listagem, trocar a tabela exibida ou pesquisar em colunas que a tela não mostra. Agora esse envio é recusado. Republique o projeto para aplicar.

## [5.93.0] — 2026-09-24

### Melhorias

- **Listagem (grid):** o Excel e o CSV exportados mostram cada coluna como a tela: CPF, CNPJ, CEP e telefone saem com a máscara, o badge sai com o rótulo e o formatador do projeto é respeitado. Republique o projeto para aplicar.
- **Listagem (grid):** no Excel, colunas de valor viram número com o formato da coluna (casas decimais, `R$`, `%`), datas viram data de verdade e os totais podem ser somados e usados em fórmulas.
- **Listagem (grid):** o alinhamento definido na coluna (esquerda, centro, direita) passa a valer também no cabeçalho e nas linhas de total do Excel.

### Correções

- **Listagem (grid):** CNPJ, telefone e códigos só com números apareciam no Excel em notação científica (`1,23457E+13`) ou sem o zero à esquerda, e textos começando com `=` viravam fórmula. Agora saem como texto, exatamente como na tela.

## [5.92.1] — 2026-09-24

### Correções

- **Listagem (grid):** no PostgreSQL, a busca geral e o filtro de coluna de texto diferenciavam maiúsculas de minúsculas (`b1` não encontrava `B1`), inclusive em colunas de relação. Agora ignoram, como já acontecia no MySQL. Republique o projeto para aplicar.
- **Filtros:** os filtros de texto do painel de filtros (contém, começa com, termina com) também passam a ignorar maiúsculas e minúsculas no PostgreSQL.
- **PDV:** a busca de produto por nome, código ou código de barras passa a ignorar maiúsculas e minúsculas no PostgreSQL.

## [5.92.0] — 2026-09-24

### Novidades

- **Traduções:** o título da tela passa a seguir o idioma do usuário quando o texto tem tradução cadastrada em Traduções no MadBuilder. Sem tradução, continua o texto original.

### Correções

- **Traduções:** o rótulo do grupo de ações da grid (`<mad-action-group>`), o título e a descrição dos passos do `<mad-wizard>`, o rótulo de `<mad-step>` e o título de `<mad-timeline-item>` saíam vazios quando escritos como chave de tradução (`:label="__('grupo.chave')"`). Agora mostram o texto traduzido.

## [5.91.0] — 2026-09-24

### Novidades

- **Documento (PDF):** `<mad-doc-page size="custom" width-mm="100" height-mm="150">` gera a página com a largura e a altura informadas, em milímetros (de 10 a 2000), para etiquetas, cupons, envelopes e formulários fora do padrão. Para virar a folha, troque os dois números.

### Melhorias

- **Login:** quem tem acesso a uma única unidade entra direto nela, sem o modal "Escolha a unidade". Com mais de uma, o modal já abre com a unidade principal do usuário marcada; a escolha de empresa também.

## [5.90.0] — 2026-09-23

### Novidades

- **Combo:** `empty-as` em `<mad-dbcombo-field>`, `<mad-dbunique-search-field>`, `<mad-dbradio-field>`, `<mad-seek>` e `<mad-seek-field>` escolhe o que gravar quando o campo fica em branco: `null` (padrão), `zero` ou `empty`.
- **Campos:** `<mad-seek>` aceita `order-by`, `:filters` e `:query` para definir a ordem e restringir os registros listados na janela de busca.
- **Campos:** `<mad-seek create="PessoaForm::onShowFromSeek">` põe um botão "Novo" ao lado de "Buscar" e no topo da janela de busca: ele abre o cadastro por cima da tela e, ao salvar, o registro novo volta selecionado no campo, com o texto e os campos preenchidos pelo `<mad-fill>`. O rótulo e o ícone saem de `create-label` e `create-icon`.
- **Combo:** `<mad-dbcombo-field create="PessoaForm::onShowNovaPessoa">` (e `<mad-dbunique-search-field>`) põe um botão "+" ao lado do combo: ele abre o cadastro por cima da tela e, ao salvar, o registro novo volta selecionado no combo. Aceita `create-label`, `create-icon` e parâmetros fixos em `:create-params`.
- **Listagem (grid):** `<mad-grid selectable>` põe uma caixa de seleção em cada linha, "marcar todos" da página e um contador; a seleção continua ao trocar de página, buscar, filtrar e reabrir a tela.
- **Listagem (grid):** `<mad-bulk-action>` cria botões de ação em lote que chamam um método do grid com os registros marcados (`method=`) ou abrem outra tela recebendo-os (`target=`); outra tela lê a seleção com `MadGridSelection::get()`.
- **Permissões:** uma tela pode abrir sem login declarando `protected static bool $public = true;`, como a página pública do MadBuilder 4.0 (portal do cliente, formulário para visitantes). O visitante a vê na largura toda, sem o menu do app, e o resto do sistema continua exigindo login.
- **Permissões:** a tela pública pode ter uma porta própria, `publicGuard()`, conferida ao abrir a tela e a cada ação dela; quem não passa é levado à tela que ela indicar, como o login do portal.
- **Login:** uma tela pública pode aparecer como link na tela de login do app declarando `protected static string $loginLink = 'Área do Cliente';`, com ícone e ordem opcionais, como o "Mostrar na tela de login" do MadBuilder 4.0.
- **Documento (PDF):** um documento também pode abrir sem login com `protected static bool $public = true;` e ter a porta `publicGuard()`, que recebe o registro pedido; sem a marca, continua exigindo login.
- **Mensagens:** `MadMessage::prompt()` abre um diálogo que pede valores antes de executar a ação — texto, número, data, hora ou lista de opções, com campos obrigatórios —, e o valor digitado chega à ação como um campo do formulário da tela. Serve, por exemplo, para perguntar o percentual ou a data antes de uma ação em lote.
- **Layout:** uma gaveta ou modal pode atualizar a tela que ficou por trás depois de salvar ou excluir, com `->refreshScreen('TelaMae')` na resposta (ou `->refreshScreen()`, sem nome, para as telas de trás). Ex.: salvar um item na gaveta e ver o total do pedido e a lista embutida já atualizados; tela fechada não é afetada.
- **Layout:** `<mad-transporter lazy>` só carrega a tela embutida quando ela aparece: numa aba, ao abrir a aba. Sem `lazy`, continua carregando junto com a página.
- **Layout:** `<mad-transporter header="title">` mostra o título da tela embutida numa linha compacta; `header="full"` mantém o cabeçalho completo dela.

### Melhorias

- **Layout:** a tela embutida com `<mad-transporter>` não repete mais o cartão, o ícone, o título e o breadcrumb de página dentro da outra; os botões dela, como "Novo", continuam. Para o cabeçalho completo, use `header="full"`.

### Correções

- **Listagem (grid):** filtros em painel lateral (`style="drawer"`) não filtravam: ao aplicar, a listagem recarregava sem os valores digitados. Vale também para os filtros de dashboard, kanban e calendário nesse estilo.
- **Filtros:** campos numérico, monetário, de rádio, data e hora, hora, texto longo, cor e as buscas de banco com rádio, marcação ou seleção múltipla sumiam da barra e do formulário de filtros (`<mad-grid-filters>` e afins). Agora aparecem e o valor chega às ações da tela, inclusive às ações em lote.
- **Combo:** salvar com combo, rádio ou busca de banco opcional em branco falhava com "invalid input syntax for type integer" (PostgreSQL) ou "Incorrect integer value" (MySQL). O campo vazio agora grava vazio (NULL).
- **Formulário:** com um formulário aberto por cima de uma listagem e campos de mesmo nome nos dois, o erro de validação aparecia no filtro da listagem, não no campo do formulário.
- **Kanban:** a busca das telas de kanban geradas pela plataforma era ignorada e o quadro mostrava todos os cards.
- **Calendário:** a busca das telas de calendário geradas pela plataforma era ignorada e todos os eventos apareciam.
- **Documento (PDF):** tabelas e repetições de documentos publicados com `:criteria` ignoravam o filtro e listavam todos os registros.
- **Detalhe:** a coluna de outra tabela (ex.: "Produto") ficava vazia na linha recém-adicionada até o registro ser salvo.
- **Detalhe:** um botão com `mad:click` entre os campos do detalhe chamava o método sem os valores da linha em edição — o método só enxergava os campos do formulário principal.
- **Campos:** no campo de busca com janela (`<mad-seek>`), o botão Selecionar falhava com "Classe inválida" e o registro escolhido não chegava ao campo.
- **Rotas:** abrir uma tela pelo nome da classe (ex.: `Mad.go('ContaPagarList')`) dava "página não encontrada"; agora abre, igual ao endereço amigável.
- **Layout:** a tecla Esc não fechava a gaveta nem a janela modal. Agora fecha a de cima, sem atropelar um calendário, combo ou confirmação aberta por cima.
- **Layout:** numa tela aberta em gaveta ou modal, o que ela mudava na tela ao abrir (esconder um botão, trocar um texto) acontecia na tela de fundo, e não na gaveta.
- **Layout:** numa ação que envia a resposta com `emit()` em vez de devolvê-la, só a mensagem chegava à tela: `closeDrawer()` e `closeModal()` não fechavam a gaveta ou o modal, e o resto do que a ação mudou não aparecia.
- **Campos:** o campo de busca com janela (`<mad-seek>`) numa grade de 3 colunas não mostrava o registro escolhido: o texto ficava escondido atrás dos botões.
- **Formulário:** na lista de registros para marcar (`<mad-dbchecklist-field>`), a coluna de outra tabela (ex.: `{fornecedor->nome}`) aparecia vazia.
- **Listagem (grid):** ao exportar uma listagem ou relatório para CSV, Excel ou PDF, a janela "Exportação concluída" mostrava o tamanho do arquivo como "0 B", embora o arquivo baixado estivesse completo.
- **Layout:** quando a tela era atualizada (por exemplo, depois de salvar um item numa gaveta), ela voltava para a primeira aba e para o topo. Agora fica na aba e na posição em que o usuário estava, inclusive nas telas embutidas.
- **Layout:** em `<mad-transporter>`, parâmetros passados como array PHP (`:params="['pedido_id' => $id]"`) eram ignorados e a tela embutida abria sem eles. Agora vale array ou `json_encode([...])`, e um valor que não pode ser lido gera um aviso no console do navegador.
- **Formulário:** ler com `$data->campo` um campo que não veio preenchido (rádio sem opção marcada, campo desabilitado, busca ao abrir a listagem) derrubava a tela com "Undefined property"; agora vale `null`, como no 4.0, e o que é gravado não muda.
- **Formulário:** a data lida com `$this->form->get('campo')` de um `<mad-date-field>` ou `<mad-datetime-field>` vinha como digitada (`24/09/2026`), e não no formato do banco como em `getData()`: `new DateTime(...)` falhava com dia acima de 12 e, nos demais, trocava dia e mês sem avisar. Agora `get()` devolve a data no formato do banco (`2026-09-24`), igual a `getData()`.

### Atenção

- **Combo:** se um desses campos de banco aponta para uma coluna de texto que não aceita vazio (`NOT NULL`), salvar em branco passa a ser recusado pelo banco — antes gravava texto vazio. Use `empty-as="empty"` no campo para manter o comportamento antigo.
- **Formulário:** código que convertia a data lida com `$this->form->get('campo')` do formato de exibição — `DateTime::createFromFormat('d/m/Y', ...)`, `explode('/', ...)` ou a troca de posição do dia e do ano — passa a receber `2026-09-24` e precisa sair. O valor que a ação `mad:change` do próprio campo recebe continua como digitado.

## [5.89.0] — 2026-09-23

### Novidades

- **Formulários:** campos e seções (`<mad-form-section>`) aceitam `disabled-when`, `readonly-when`, `required-when` e `visible-when` para mudar de estado conforme o valor de outro campo do formulário, sem JavaScript. Exemplo: `disabled-when="{tipo} != 2"`. Campo desabilitado não é enviado ao salvar; escondido ou somente leitura continua sendo enviado.

### Correções

- **Campos:** a lista de opções desabilitada continuava com aparência de habilitada; agora aparece esmaecida, como os outros campos desabilitados.

## [5.88.0] — 2026-09-22

### Novidades

- **Campos:** novo atributo `label-gap` em todo campo de formulário — a distância vertical entre o label e o campo (vale também entre o campo e a dica). Número = pixels (`label-gap="8"`); qualquer unidade CSS é aceita.
- **Formulários:** `<mad-form label-gap="8">` aplica a distância a todos os campos do formulário de uma vez. Um campo com `label-gap` próprio continua mandando no dele.
- **Temas:** a distância label↔campo virou variável de tema (`--mad-label-gap`, padrão 5px) e pode ser ajustada para o app inteiro no editor de temas do MadBuilder.

## [5.87.1] — 2026-09-21

### Correções

- **Usuários:** na lista de usuários (e na de usuários da unidade), a ação da linha passa a se chamar "Reenviar convite" enquanto o convite está pendente, igual ao botão do cadastro; nos demais casos continua "Enviar link para definir a senha".
- **Usuários:** depois de copiar o link, ativar/desativar ou clonar alguém pela lista, a linha atualizada mostrava a coluna Senha em branco até recarregar a página.

## [5.87.0] — 2026-09-21

### Novidades

- **Usuários:** o cadastro em Administração › Usuários ganhou a opção "Convidar por e-mail": a pessoa recebe um link, define a própria senha e entra. O link vale 7 dias e só funciona uma vez; a lista mostra "Convite pendente" até isso acontecer.
- **Usuários:** ações "Reenviar convite" / "Enviar link para definir a senha" e "Copiar link de convite" na lista e no cadastro — o link copiado serve para apps sem e-mail configurado ou para enviar por outro canal. Vale também para o administrador da unidade.
- **Autenticação:** política de senha em Preferências › Segurança › Senha e Acesso: "Exigir troca de senha no primeiro acesso" (para senha definida pelo administrador) e "Validade da senha (dias)". Ao entrar, a pessoa vê a janela "Trocar senha" com o motivo e só continua depois de definir uma senha nova, diferente da atual.
- **Usuários:** caixa "Exigir troca de senha no próximo acesso" no cadastro, para forçar uma pessoa específica; a coluna Senha da lista mostra Convite pendente, Troca exigida, Expirada ou OK.
- **Preferências:** o texto do e-mail de convite pode ser editado em Preferências › E-mail › Convite (seção "Convite de usuário").

### Melhorias

- **Autenticação:** senha que expira no meio de uma sessão longa encerra a sessão e o login avisa o motivo.
- **Usuários:** clonar um usuário não copia mais a senha do original — o clone nasce sem senha própria, pronto para receber o convite.

### Correções

- **Autenticação:** a tela "Redefinir senha" só mostra "Criar conta" quando o auto-cadastro está ligado; antes o botão levava a um formulário que sempre recusava.

## [5.86.0] — 2026-09-20

### Novidades

- **Menu:** Administração ganhou dois grupos — **SaaS** (Planos, Módulos, Assinaturas, Extras, Cobrança) e **Site** (Contatos, Blog). A lista de telas soltas ficou curta e as configurações do produto e do site público passaram a ter endereço próprio. Republique o projeto ou sincronize o menu na Central de Comando para aplicar.

### Melhorias

- **Menu:** ao abrir uma tela pelo endereço (atualizar a página ou favorito), o menu marca a tela atual e abre o grupo onde ela está.
- **Menu:** a seta do grupo gira ao abrir e ao fechar.
- **Menu:** no modo só menu superior, as telas que ficam dentro de um grupo aparecem no buscador de aplicativos, com o nome do grupo acima; buscar "SaaS" encontra as telas dele.

### Correções

- **Menu:** clicar num grupo do menu lateral (submódulo de projeto ou os grupos novos) abria o grupo e, no mesmo instante, levava o app para a tela de login. Agora só abre e fecha o grupo.
- **Menu:** a busca do buscador de aplicativos (modo só menu superior) escondia colunas inteiras, mas nunca as telas que não batiam com o texto dentro de uma coluna. Agora filtra tela a tela.

## [5.85.1] — 2026-09-20

### Correções

- **Site público:** a lista de recursos de cada plano mostrava um marcador quadrado ao lado do ícone de confirmação. Ficou só o ícone.

## [5.85.0] — 2026-09-20

### Novidades

- **Site público:** o app ganha um site na raiz do endereço (`/`, `/planos`, `/sobre`, `/contato`, `/blog`, `/cadastro`…), sem login, com as cores e o logo do tema. As páginas são criadas no MadBuilder como tipo "Site público" e aceitam HTML, CSS e JavaScript livres, além dos blocos prontos `<mad-site-*>` (cabeçalho, hero, recursos, planos, depoimentos, logos, perguntas frequentes, chamada, contato, rodapé, texto longo, blog). Sem página inicial publicada, o endereço continua indo para o login.
- **Site público:** a seção de planos lê os planos públicos cadastrados em Administração › Planos, com alternância mensal/anual e o botão certo para cada plano (teste grátis, assinar ou falar com vendas).
- **Site público:** formulário de contato grava os interessados em Administração › Site › Leads (com origem e campanha), avisa o dono por e-mail e tem proteção contra robôs (campo-armadilha, limite por endereço e reCAPTCHA opcional).
- **Site público:** blog com lista e página de post (endereço amigável, resumo, capa, título e descrição para buscadores), editado em Administração › Site › Posts. Rascunho não aparece no site.
- **Cadastro self-service:** com o licenciamento ligado e a opção "Cadastro self-service no site" ativa (Preferências › Site), um visitante escolhe o plano, cria a conta e entra no app já como administrador da própria unidade, com licença e teste grátis do plano. Plano sem teste e com cobrança ativa leva direto ao pagamento.
- **SEO:** as páginas do site trazem título, descrição, endereço canônico, prévia para redes sociais e dados estruturados; o app responde `sitemap.xml` e `robots.txt` automaticamente.

### Atenção

- **Site público:** ações reativas em página de site só rodam se a página as declarar explicitamente; qualquer outra chamada anônima é recusada. Os formulários de contato e cadastro são envios simples, sem sessão.

## [5.84.0] — 2026-09-19

### Novidades

- **Programas:** ao escolher a classe da tela no cadastro de Programa, as ações aparecem sozinhas: as cinco padrão (Visualizar, Incluir, Editar, Excluir, Exportar) mais as ações próprias da tela, como "Aprovar orçamento". O botão "Atualizar da classe" relê a tela; linhas digitadas à mão continuam valendo. A Central de Comando e a atualização do app preenchem os programas que ainda não têm ações.
- **Programas:** no código da tela, `#[MadPermission('Rótulo')]` sobre um método dá nome à ação na tela de Perfis e a mantém na lista mesmo quando o nome do método parece navegação; `#[MadPermission(permission: false)]` tira o método da lista. O rótulo aceita uma chave de tradução, e as ações próprias das telas do sistema (Clonar, Impersonar, Ativar/Desativar…) já aparecem no idioma do usuário.
- **Preferências:** nova opção "Ações sem permissão" na aba Segurança: os botões que a pessoa não pode usar ficam **Desabilitados, com dica** ou **Ocultos**. O valor escolhido aqui vence o que veio da plataforma.

### Correções

- **Permissões:** as ações marcadas no perfil e no grupo (Incluir, Editar, Excluir, Exportar e as próprias da tela) não valiam: um perfil só com Visualizar salvava, excluía e exportava. Agora o app recusa a ação no servidor, e o botão some ou fica cinza com a dica "Sem permissão para excluir" conforme a preferência. Vale para botões de formulário, ações de listagem, de detalhe e o menu Exportar.
- **Permissões:** a exclusão embutida das listagens (`<mad-grid del>`) passava por fora das permissões da tela. Agora responde ao perfil como as outras ações.
- **Preferências:** mudar o identificador de login ou a nova opção de ações em Preferências só valia depois de limpar o cache. Agora vale na hora.

### Atenção

- **Permissões:** perfis e grupos que já tinham caixinhas desmarcadas passam a bloquear de verdade. Quem nunca marcou nada continua com acesso completo. Revise os perfis antes de publicar.
- **Permissões:** nos campos de lista com "adicionar linha", nos anexos e comentários e nos botões de desfecho de aprovação o app já recusa a ação, mas o botão continua aparecendo nesta versão.

## [5.83.3] — 2026-09-19

### Melhorias

- **Minha conta:** trocar de aba (Perfil, Assinatura, Faturas, Pagamento, Dados de cobrança) não recarrega mais o app inteiro; só o conteúdo muda, como nos itens do menu.

## [5.83.2] — 2026-09-19

### Correções

- **Dashboard:** os widgets do app publicado mostravam uma faixa "SQL DEBUG" embaixo de cada indicador e gráfico, com a consulta e os valores reais, mesmo sem depuração ligada. Agora ela só aparece quando você pede.
- **Relatório:** esconder uma coluna pelo seletor desalinhava a faixa de total do grupo — os valores apareciam uma coluna à direita e recarregar não resolvia. As faixas de sub-total já acompanhavam o seletor.
- **Calendário:** no modo de recursos, o nome e a cor da faixa aceitavam só uma coluna. Uma máscara como `{nome} - andar {andar}` deixava a faixa sem nome.
- **Passo a passo:** `<mad-steps>` escrito com abertura e fechamento (`<mad-steps ...></mad-steps>`) e a trilha em `:steps` perdia a trilha inteira e o indicador saía vazio.
- **Linha do tempo:** `<mad-timeline>` com os itens em `:items`, sem `<mad-timeline-item>`, aparecia vazia.
- **App gerado:** um container escrito como tag única — `<mad-detail-form ... />`, `<mad-field-list ... />`, `<mad-timeline ... />`, `<mad-pivot-table ... />`, `<mad-wizard ... />`, `<mad-detail-fields ... />`, `<mad-action-group ... />`, `<mad-db-blocks-form ... />`, `<mad-db-blocks-row ... />`, `<mad-tree-actions ... />`, `<mad-tree-context-menu ... />`, `<mad-menu-item ... />`, `<mad-menu-label ... />` e `<mad-timeline-item ... />` — não era reconhecido: a tela abria em branco, sem mensagem de erro. As duas formas de escrever passam a valer.

## [5.83.1] — 2026-09-18

### Melhorias

- **Cobrança:** a tela Administração › Cobrança foi reorganizada em abas (Provedor, Formas de pagamento, Inadimplência e Regras), com a chave "Cobrança ativada" sempre à vista no topo e o Ambiente junto das credenciais. A régua de inadimplência ganhou uma linha do tempo que acompanha os prazos digitados. Um erro ao salvar agora marca o campo e abre a aba onde ele está.

## [5.83.0] — 2026-09-18

### Novidades

- **Permissões:** uma pessoa pode ter vários perfis na mesma unidade e acumula as permissões de todos. Em Usuários da unidade e em Vincular usuário existente o perfil virou lista de marcação. No cadastro global de Usuários, aba Unidades, os perfis aparecem na linha e são definidos no botão "Perfis e módulos". Rode as migrations pendentes na Central de Comando para aplicar.

### Correções

- **Planos:** a lista "Extras que este plano aceita" abria com o combo vazio, e salvar a tela descartava os extras do plano. Agora o combo lista os extras ativos com o escolhido selecionado.
- **Usuários:** o botão "Módulos liberados" da aba Unidades respondia "Você não tem acesso a esta tela" para o dono do app. Agora abre. Rode as migrations pendentes para aplicar em apps já publicados.
- **Login:** uma unidade em que o vínculo da pessoa foi desativado ainda aparecia na escolha de unidade e só recusava ao confirmar. Agora não aparece.
- **Minha conta:** teste grátis terminado sem plano mostrava "Acesso suspenso por falta de pagamento" com uma lista de faturas vazia, sem caminho de volta. Agora mostra "Seu teste gratuito terminou" e o botão Escolher um plano.
- **Minha conta:** o aviso de atraso dizia "Não conseguimos cobrar" mesmo sem cartão cadastrado, com o nome da forma de pagamento no meio da frase. Sem renovação automática no cartão, o aviso passa a dizer que a fatura venceu e não foi paga.
- **Passo a passo:** `<mad-steps>` com progresso espremia os nomes dos passos para a direita, em qualquer tela. Valia desde a primeira versão do componente.
- **Cobrança:** com o licenciamento desligado, a tela de Cobrança dizia para ligá-lo sem dizer onde. Agora aponta o caminho na plataforma. O formulário de Plano explica onde o preço aparece quando a cobrança está desligada.

## [5.82.3] — 2026-09-18

### Correções

- **Menu:** com só o menu superior ligado (lateral desligada), a faixa superior e o mega-menu mostravam apenas os módulos do projeto — Administração, Documentos e Logs sumiam do app. Agora a faixa também traz o que só existia no menu lateral, sem repetir módulo. Com a lateral ligada nada muda.

## [5.82.2] — 2026-09-18

### Melhorias

- **Assinaturas:** clientes em cortesia ou sem cobrança aparecem em Administração › Assinaturas, no bloco "Contratos sem cobrança", com atalho para o cadastro do cliente.
- **Assinaturas:** plano ou extra que já tem cliente não pode mais ser excluído. A tela orienta a desativar.
- **Botões:** `<mad-btn>` passa a aceitar `title` e `aria-label`. Botões só com ícone ganham nome para leitores de tela.

### Correções

- **Formulários:** `<mad-select-field>` com as opções escritas dentro da tag e sem opção vazia abria sempre na primeira opção, ignorando o valor gravado. Quem salvava a tela gravava a opção errada sem perceber. Agora abre no valor gravado. Campos com `:items` não mudam.
- **Segurança:** com a depuração desligada, uma tela com erro mostrava trecho do código e caminho de arquivos ao usuário. Agora aparece um aviso simples com um código de erro, e o detalhe vai para o log.
- **Permissões:** acesso negado mostrava "403 — Permission denied" em inglês, fora do layout. Agora aparece dentro do app, no idioma do usuário, com botão para voltar ao início.
- **Formulários:** o aviso de campo obrigatório mostrava o nome da coluna ("O campo name"). Agora usa o rótulo da tela, e o título do aviso segue o idioma do usuário.
- **Formulários:** `<mad-checkbox-group-field>` entregava as opções marcadas em formato diferente dos outros campos de múltipla escolha. Agora entrega a lista separada por vírgula.
- **Celular:** `<mad-steps variant="dots">` sobrepunha os nomes dos passos em tela estreita.
- **CEP e CNPJ:** quando a consulta automática não estava disponível, o usuário final via instruções de configuração do servidor. Agora vê "Consulta automática indisponível. Preencha os dados manualmente."
- **Idiomas:** apps em inglês respondiam erro em todas as telas depois da versão 5.82.0.
- **Assinaturas:** renovação com troca de plano agendada cobra o plano novo, renovação de valor zero não gera mais atraso, e salvar uma unidade não altera mais a assinatura do cliente.

### Atenção

- Se o seu app tem telas com `<mad-select-field>` e opções dentro da tag, confira os registros editados por elas: o valor pode ter sido trocado pela primeira opção da lista. No app padrão isso atingia Cotas de IA e a aba IA das Preferências.

## [5.82.1] — 2026-09-18

### Correções

- **Formulários:** um combo dependente com regra de carregamento (`:filters`) passa a respeitar a regra — antes ela era aceita e ignorada, e o combo listava também os registros que a regra excluía. Vale no primeiro carregamento da tela e quando o campo pai muda.


## [5.82.0] — 2026-09-18

### Novidades

- **Minha conta (assinatura):** o administrador da unidade ganha as abas Assinatura, Faturas, Pagamento e Dados de cobrança. Ali ele vê o plano, o uso, a próxima cobrança, troca de plano, compra extras, paga e cancela, sem depender do dono do app.
- **Troca de plano:** o upgrade vale na hora e cobra só a diferença dos dias que faltam no ciclo, com o cálculo mostrado na tela. O downgrade vale no fim do ciclo, sem cobrança nem reembolso, e o cliente escolhe quem continua ativo quando o novo plano tem menos usuários.
- **Extras:** usuários extras por assento, módulos avulsos e pacotes de uso somam à mensalidade sem trocar de plano. O aviso de limite de usuários passa a oferecer "Adicionar usuários extras" e "Mudar de plano" ao administrador da unidade.
- **Pagamento:** Pix, cartão e boleto por Mercado Pago, Banco Inter ou Stripe, ou cobrança manual com instruções do dono. O número do cartão nunca passa pelo app. Renovação automática no cartão só existe com Stripe; nos demais, o cliente recebe a fatura para pagar.
- **Faturas e nota fiscal:** o cliente paga fatura em aberto direto da lista e baixa recibo. O dono envia o arquivo da nota fiscal (PDF ou XML) em cada fatura e o cliente baixa em Faturas.
- **Inadimplência:** nova tentativa, aviso final, suspensão e cancelamento seguem prazos que o dono define. Suspenso, o cliente perde os módulos mas continua entrando para regularizar. Os dados ficam guardados pelo prazo configurado.
- **Teste gratuito e ciclo anual:** cada plano tem preço mensal, preço anual e dias de teste próprios, além de aparecer ou não na vitrine.
- **Painel do dono:** telas novas em Administração: Assinaturas (receita recorrente, trocar plano sem cobrança, cortesia, estender validade, marcar fatura como paga, pagamentos a conciliar), Extras e Cobrança (provedor, formas aceitas, prazos).

### Melhorias

- **Usuários da unidade:** "Ativar/Desativar" passa a valer só para aquela unidade. Um contador desativado em um cliente continua ativo nos outros.

### Atenção

- Nada muda enquanto a cobrança estiver desligada (padrão). Ela exige o licenciamento ligado e é ativada pelo dono em Administração › Cobrança. Republique o projeto para receber as telas novas.
- As credenciais do provedor de pagamento são digitadas só no app, em Cobrança, e ficam cifradas. Cadastre no provedor a URL de aviso de pagamento mostrada nessa tela.


## [5.81.1] — 2026-09-18

### Correções

- **Formulários:** a tela de consulta (só leitura) com listagens de detalhe abria com erro em vez de mostrar o registro. Agora as listagens do detalhe carregam normalmente.

## [5.81.0] — 2026-09-18

### Novidades

- **Login:** o app pode identificar o usuário pelo apelido (login), pelo e-mail ou pelos dois — a tela de login ajusta rótulo, ícone e teclado sozinha. A escolha vem das Propriedades do projeto no MadBuilder (Contas → Entrar com). O apelido continua existindo no cadastro.
- **Unidades e empresas (licenciamento):** com o licenciamento ligado no painel Multi-tenancy & Banco, cada unidade — ou cada empresa com várias unidades — vira um cliente com dados do contratante (razão social, CNPJ, contato), plano, módulos contratados, módulos avulsos, data de validade e limite de usuários. Unidade sem licença própria herda a da empresa.
- **Planos e Módulos:** telas novas em Administração. Os módulos do projeto aparecem sozinhos (vêm da geração); um plano é um pacote de módulos com limite de usuários.
- **Perfil por unidade:** o mesmo usuário pode ter perfil e módulos diferentes em cada unidade que acessa. Menu e permissões mudam ao trocar de unidade, sem sair do app.
- **Usuários da unidade:** o administrador da unidade ganha uma tela para criar, editar, desativar e vincular usuários da própria unidade, escolher perfil e módulos liberados e enviar o link para a pessoa definir a senha. O limite de usuários do contrato é respeitado; a senha nunca passa pelo administrador.
- **Perfis:** o dono do app marca quais perfis ficam disponíveis ao administrador da unidade; perfis internos da equipe nunca aparecem para o cliente nem podem ser atribuídos por ele.
- **Licença vencida:** as telas dos módulos vencidos somem, a barra superior mostra um aviso e a lista de unidades no login sinaliza a situação. O acesso não é bloqueado, para o cliente conseguir falar com o suporte e renovar.

### Atenção

- Nada muda enquanto o licenciamento estiver desligado (padrão). Apps já publicados recebem as tabelas novas pelas migrations do framework em Central de Comando → Migrations → Migrar pendentes. As telas, rotas e traduções novas chegam ao republicar o projeto.
- Perfis já existentes começam indisponíveis ao administrador da unidade; marque no cadastro de Perfis quais ele pode atribuir.


## [5.80.0] — 2026-09-17

### Novidades

- **Relatório:** campos próprios do PDF (ex.: `{CNPJ}`) agora podem ser valores fixos definidos no MadBuilder, sem código — chegam ao app pelo mesmo arquivo do cabeçalho padrão do projeto. A classe global de valores calculados passa a ser `App\Helpers\PdfExportPlaceholders` (o MadBuilder cria o esqueleto dela com um clique); `App\Support\PdfExportPlaceholders` continua aceita. Ordem: página, depois classe, depois valores fixos.

## [5.79.0] — 2026-09-17

### Novidades

- **Relatório:** o cabeçalho e o rodapé do PDF exportado ganham `{UNIT_NAME}` (unidade ativa), `{USER_NAME}` (quem exportou) e `{TENANT_NAME}` (empresa). Sem unidade ou empresa, o campo sai em branco.
- **Relatório:** a tela pode definir campos próprios para o PDF (ex.: `{CNPJ}`) com o método `exportPdfPlaceholders()`; um valor comum a todas as telas vale pela classe `App\Support\PdfExportPlaceholders`. Os campos são texto puro; `{LOGO}` e a paginação não podem ser sobrescritos.

## [5.78.0] — 2026-09-16

### Novidades

- **Login:** o tamanho do logo da tela de login passa a ser configurável pelo tema (altura e largura máxima). Antes o logo tinha altura fixa e marcas com margem ficavam pequenas demais. Sem configuração, o tamanho continua o mesmo.
- **Menu:** o logo acima do menu também passa a ter altura e largura máxima configuráveis pelo tema, até o limite da barra superior. Sem configuração, o tamanho continua o mesmo.

## [5.77.0] — 2026-09-16

### Novidades

- **Listagem (grid):** `require-filter` obriga o usuário a preencher ao menos um filtro antes de buscar. A tela abre vazia, e Aplicar, Atualizar, ordenar ou trocar a quantidade por página sem nenhum filtro mostram um aviso em vez de carregar a tabela inteira.
- **Listagem (grid):** `require-filter-fields="nome,cpf"` define quais filtros liberam a busca; basta preencher um deles.
- **Listagem (grid):** `load-hint="..."` troca o texto da listagem vazia, e `no-load-button` oculta o botão Carregar registros. Com `require-filter` o botão já não aparece.

### Melhorias

- **Listagem (grid):** o texto da listagem que abre vazia não manda mais clicar em Buscar, que não existe em telas com o botão Aplicar, e deixou de aparecer repetido no rodapé.

## [5.76.1] — 2026-09-14

### Melhorias

- **Relatório:** quebras ganham contraste por nível, subtotais identificam seu grupo e o total geral recebe destaque. Atualize o framework do app para aplicar.

## [5.76.0] — 2026-09-12

### Novidades

- **Listagem (grid):** a quebra pode ser por dia, semana, mês ou ano de um campo de data — `group-by="data_venda|day"` (também `|week`, `|month`, `|year`). Antes, numa coluna com data e hora, cada horário virava um grupo.
- **Listagem (grid):** sem `group-mask`, o título da quebra por data já sai pronto no idioma do projeto: `09/03/2026` no dia, `Março/2026` no mês, `2026` no ano e `Semana 11/2026` na semana.
- **Listagem (grid):** a granularidade combina com campo de outra tabela (`group-by="venda->data|day"`) e com quebra em vários níveis (`group-by="data_venda|day,vendedor_id"`). Vale também em `<mad-data-table>`, nos sub-totais, no saldo acumulado que zera na quebra, no PDF, no Excel e no CSV.

### Correções

- **Listagem (grid):** quando o campo da quebra estava vazio (uma data em branco, por exemplo), o título do grupo saía com o texto do próprio código (`{data|date}`) na tela, no PDF e no CSV. Agora o título fica em branco; só um campo que não existe continua aparecendo como código, para o erro não passar despercebido.
- **Listagem (grid):** em `<mad-data-table>`, uma máscara de quebra com formatação no campo (`group-mask="{data|date}"`) era cortada ao meio e o grupo saía com o texto quebrado.

## [5.75.0] — 2026-09-12

### Novidades

- **Listagem (grid):** a quebra pode ser por um campo de outra tabela — `group-by="rubrica->codigo"`, com quantos níveis forem necessários (`cidade->estado->nome`). Os grupos, os sub-totais, o saldo acumulado que zera na quebra, o PDF, o Excel e o CSV seguem o mesmo agrupamento.
- **Listagem (grid):** `order-by` e a ordenação padrão aceitam campo de outra tabela (`order-by="cidade->nome asc"`), inclusive misturado com campos da própria tabela.

### Correções

- **Listagem (grid):** uma quebra com o nome vindo de outra tabela mostrava o texto do próprio código na tela (`Vendedor: {vendedor->nome}`) em vez do nome. Republique o projeto para aplicar.
- **Listagem (grid):** agrupar por um campo de outra tabela juntava todos os registros num único grupo em branco, sem avisar. Quando o caminho não existe, o agrupamento é ignorado e o aviso aparece no log em vez de a tela mentir.
- **Listagem (grid):** uma coluna escrita como `cidade->nome` (sem chaves) aparecia vazia.
- **Listagem (grid):** ordenar por campo de outra tabela na abertura da tela derrubava a listagem com erro. Quando a ordenação não é possível (tabela em outro banco), a tela abre sem ela e registra o motivo.
- **Listagem (grid):** telas com campo de outra tabela faziam uma consulta por registro exibido; agora buscam tudo de uma vez.

## [5.74.0] — 2026-09-12

### Novidades

- **Listagem (grid):** uma coluna pode exibir saldo acumulado linha a linha (`running`), zerando a cada quebra (`running-reset="group"`) e partindo de um saldo inicial (`running-start`). O rodapé dessa coluna mostra o saldo final, não a soma dos saldos.
- **Listagem (grid):** `row-detail` acrescenta uma segunda linha descritiva abaixo de cada registro, com a mesma sintaxe de máscara da quebra. Aparece na tela e no PDF; Excel e CSV continuam com uma linha por registro.
- **Listagem (grid):** `group-band="cells"` alinha os totais da quebra sob as colunas correspondentes, e `group-total-label` troca o rótulo do sub-total (aceita `{group}`).
- **Relatório:** o cabeçalho e o rodapé do PDF aceitam `{PERIOD}`, `{FILTERS}` e `{SUBTITLE}` — o período e os filtros escolhidos saem impressos. Republique o projeto para aplicar.
- **Relatório:** `export-title`, `export-subtitle` e `export-filename` podem ser declarados direto na listagem e aceitam `{PERIOD}` no texto.
- **Listagem (grid):** as máscaras de quebra e de linha descritiva aceitam formatação no campo (`{valor|money}`).
- **Relatório:** as cores das faixas de quebra e de total do PDF podem ser trocadas por projeto.

### Correções

- **Relatório:** o sub-total da quebra deixa de esconder o valor da primeira coluna no PDF, e o rótulo deixa de sobrescrever esse valor no Excel e no CSV.
- **Listagem (grid):** `total-mask` passa a funcionar na coluna, e o total da quebra usa a mesma formatação do total geral.
- **Listagem (grid):** o título de exportação declarado na tela deixa de se perder ao gerar o PDF.
- **Listagem (grid):** os filtros ativos voltam a mostrar o valor escolhido nos atalhos e na barra de filtros; apareciam em branco.

## [5.73.0] — 2026-09-11

### Correções

- **Listagens:** os botões de ação da linha (Excluir, ações com confirmação, ações do menu e dos cards) não respondiam em tabelas cuja chave primária é UUID ou outro texto; só chave numérica funcionava. Vale também para a linha reaparecida depois de uma atualização parcial. Editar em linha já funcionava e continua igual.
- **Formulários:** `display` com relação, como `{nome} | {estado->sigla}`, mostrava a parte da relação em branco ("Porto Alegre | ") em `<mad-dbcombo-field>` e nos demais campos de banco (dbselect, dbradio, checkbox-group, select-check, sort-list, checklist), inclusive no combo dependente, no recarregamento do cadastro rápido e na busca de `<mad-dbunique-search-field>` / `<mad-dbmulti-search-field>`. A relação pode estar declarada no model ou ser inferida pela coluna `estado_id`; chain de dois níveis (`{estado->pais->nome}`) também funciona. A busca digitada continua filtrando só pelas colunas da própria tabela.
- **Listagens (edição em linha):** confirmar uma célula editada em linha também falhava em silêncio com chave UUID.
- **Calendário:** arrastar ou redimensionar um evento de tabela com chave UUID não gravava a alteração; passa a gravar.
- **Kanban:** em quadros de tabela com chave UUID ou outro texto, clicar num card abria sempre o registro errado, arrastar entre colunas não gravava e as ações do card não faziam nada. Agora o card carrega a chave real.
- **Fluxos de aprovação e Conciliação:** registros de tabela com chave UUID ou outro texto não podiam ser enviados para aprovação nem conciliados — o vínculo com o registro se perdia na gravação e o mapa do fluxo nunca aparecia. Republique o projeto para aplicar (a alteração inclui uma atualização do banco).

### Atenção

- **Kanban:** quadros de tabela com chave UUID ou texto: se a sua página sobrescreve `afterCardMove`, troque o parâmetro `int $cardId` por `int|string $cardId` — com `int` o gancho é ignorado nesses quadros (páginas com chave numérica não mudam nada).

## [5.72.0] — 2026-09-11

### Novidades

- **Listagem (grid):** nova opção `no-auto-load` no `<mad-grid>` — a listagem abre vazia e só consulta o banco depois do primeiro Buscar, filtro ou ordenação (o "Carregar registros ao abrir = Não" do MadBuilder 4). Indicada para tabelas com milhares de registros. A tela mostra a dica e um botão "Carregar registros"; Limpar filtros volta ao estado vazio e a exportação pede para carregar antes.

## [5.71.0] — 2026-09-11

### Melhorias

- **Usuário logado:** `auth()->user()`, `auth()->id()`, `Auth::check()` e `request()->user()` passam a enxergar o usuário logado no app (o mesmo de `session('userid')`) em toda tela e ação reativa. Código que gravava `created_by = auth()->id()` deixava o campo vazio em silêncio; agora grava o usuário certo. `session('userid')` continua valendo.

## [5.70.1] — 2026-09-11

### Correções

- **Detalhe:** o total no rodapé da listagem (`<mad-col total="sum">`) saía sem a formatação da coluna — `9.990` no total enquanto a linha mostrava `9.990,00`. Agora o total usa o mesmo formato da célula (`transform`, `num=`, `money=`), e `total="avg"`, `"min"` e `"max"` passam a funcionar no detalhe, como na listagem principal.

## [5.70.0] — 2026-09-11

### Correções

- **Campos:** data preenchida pela plataforma (ao reabrir uma linha do detalhe para editar, por `<fill>`, pela busca de registro ou por `$this->form->set()`) aparecia embaralhada — `11/09/2026` virava `20/26/0911` — e essa data inválida era a que o próximo salvamento gravava. Vale para data e para data/hora.

## [5.69.3] — 2026-09-11

### Correções

- **Busca (dbseek):** campo auxiliar de dinheiro ou numérico preenchido ao escolher um registro mostrava o valor antigo na tela, e o preenchimento acertava o campo de mesmo nome do formulário principal quando a busca estava dentro de um sub-form de detalhe.
- **Campos:** busca de CEP e de CNPJ que preenche campo de dinheiro ou numérico (capital social, número) gravava o valor sem atualizar o que aparece na tela.

## [5.69.2] — 2026-09-11

### Correções

- **Combo:** `<fill>` não preenchia campo de dinheiro nem numérico: o valor chegava do servidor, entrava no dado enviado, mas a tela continuava mostrando "0,00". Agora o campo mostra o valor preenchido.
- **Combo:** `<fill>` disparado dentro do sub-form de um `<mad-detail-form>` escrevia no campo de mesmo nome do formulário principal. Agora preenche o campo da linha em edição.
- **Listagem (grid):** o mesmo acerto vale para campo de dinheiro preenchido por `on-change` de coluna do field-list, que antes ignorava as casas decimais configuradas.

## [5.69.1] — 2026-09-11

### Correções

- **Assets:** correção de framework não chegava ao navegador: o JS ficava preso no cache e a tela seguia com o bug já resolvido, mesmo depois de republicar. Agora cada arquivo do MAD carrega a versão do framework no endereço e o navegador busca a cópia nova sozinho. Se você ainda vê comportamento antigo em um app publicado antes desta versão, force um recarregamento (Ctrl+Shift+R / Cmd+Shift+R) uma última vez.

## [5.69.0] — 2026-09-11

### Novidades

- **Detalhe:** `mad:change` agora funciona nos campos do sub-form. O método recebe o valor do campo, lê os outros campos da linha em edição com `$this->form->get('campo')` e devolve o resultado com `$this->form->set('campo', valor)` — útil para calcular total a partir de quantidade × preço.

### Correções

- **Detalhe:** campo com `mad:change` dentro do sub-form em `mode="drawer"` ou `mode="modal"` respondia "Método não permitido". O evento chegava na tela errada; agora vai para o formulário dono do detalhe.
- **Campos:** valor definido por `$this->form->set()` em campo numérico ou de dinheiro atualizava o dado enviado, mas a tela continuava mostrando o número antigo.
- **Campos:** `mad:change` em campo numérico ou de dinheiro entregava o valor ANTERIOR ao método. Agora entrega o valor recém-digitado, cru (com ponto decimal) — se o seu método desfazia a máscara pt-BR do valor recebido, remova essa conversão e use `(float)`.
- **Detalhe:** ao reabrir uma linha para editar, campo com `:decimals="3"` (ou diferente de 2) voltava arredondado para duas casas.

## [5.68.2] — 2026-09-11

### Correções

- **Detalhe:** em `mode="drawer"`, a coluna de outra tabela continuava vazia na linha adicionada e ficava em branco ao editar a linha. Agora o servidor resolve a coluna também no drawer, e a edição nunca apaga o valor.
- **Detalhe:** `before-add` com `mode="drawer"` descartava a linha sem aviso. A linha passa a entrar na listagem.
- **Detalhe e Listagem (grid):** coluna `{produto->categoria_produto->nome}` vinha vazia quando a relação no model tinha outro nome (`categoriaProduto`) ou não existia. Agora a coluna resolve pelo campo `categoria_produto_id`, buscando o registro no banco.

## [5.68.1] — 2026-09-11

### Correções

- **PDV:** o catálogo de produtos não mostrava o estoque no card, mesmo com a coluna de saldo configurada no `<mad-pdv>`. O saldo passa a aparecer junto do preço, destacado quando está zerado. Republique o projeto para aplicar.

## [5.68.0] — 2026-09-11

### Novidades

- **Detalhe:** `<mad-col transform="...">` no `<mad-detail-form>` passa a valer, igual à listagem principal: Real (`money`), CPF, CNPJ, CEP, telefone, datas, percentual, booleano e transformadores próprios. Antes a coluna mostrava o valor cru.
- **Detalhe:** colunas `num=` e `html` no detalhe também eram exibidas cruas; agora formatam.

### Correções

- **Detalhe:** coluna de outra tabela (`{produto->nome}`) ficava vazia na linha adicionada pelo botão "Adicionar" e mostrava o nome antigo ao trocar o produto na edição. Agora o servidor resolve a coluna logo após adicionar ou editar a linha.
- **Detalhe:** coluna calculada com `evaluate` era mostrada na tela mas não gravada no banco quando a linha vinha do servidor.
- **Detalhe:** coluna de relacionamento que não resolve (relação não declarada no model) agora registra o motivo no log em vez de ficar vazia em silêncio. Formatador com nome errado também.

### Atenção

- **Detalhe:** transformador próprio (`Classe::metodo`) formata as linhas carregadas do banco; a linha recém-adicionada aparece formatada depois de salvar. Formatadores padrão (`money`, `cpf`, `date`...) formatam na hora.

## [5.67.4] — 2026-09-10

### Correções

- **PDV:** o cupom não mostrava as colunas extras configuradas com `<mad-pdv-column>` (o navegador ainda registrava um aviso no console a cada venda finalizada).

## [5.67.3] — 2026-09-10

### Correções

- **PDV:** produtos com o campo de "ativo" gravado como `T`, `true` ou `S` (em vez de 1) não apareciam na busca nem no bip, só o aviso "Produto não encontrado". A frente de caixa passa a reconhecer esses valores como ativo; um `active-value` próprio continua sendo comparado exatamente.

## [5.67.2] — 2026-09-09

### Correções

- **App gerado:** aplicação sem chave de segurança definida (`APP_KEY`) e com ambiente fora dos nomes `production`/`staging` — vazio, `prod`, `homolog`, `qa` ou até `PRODUCTION` em maiúsculas — subia usando uma chave pública embutida no framework, sem avisar. Agora só ambiente de desenvolvimento reconhecido aceita essa chave; qualquer outro recusa iniciar.

### Atenção

- **App gerado:** se algum ambiente seu roda sem `APP_KEY` definida, ele passa a recusar operar com uma mensagem explicando o que falta. Rode `php artisan key:generate` (e `php artisan config:cache`, se você usa cache de configuração). Depois de definir a chave, telas abertas no navegador precisam ser recarregadas uma vez.

## [5.67.1] — 2026-09-09

### Correções

- **Listagem (grid):** a edição inline gravava qualquer coluna da tabela, e não só as marcadas como editáveis — bastava uma requisição forjada para alterar campos que a listagem nunca mostrou. Agora a gravação só aceita coluna declarada editável. Atualize o framework.

### Atenção

- **Listagem (grid):** se alguma tela gravava por edição inline uma coluna que não está marcada como editável na listagem, essa gravação passa a ser recusada (a célula volta ao valor do banco). Marque a coluna como editável para liberar.

## [5.67.0] — 2026-09-09

### Novidades

- **Campos:** `empty-as` nos campos numéricos (`<mad-number-field>`, `<mad-money-field>`, `<mad-numeric-field>`, `<mad-spinner-field>`, `<mad-range-field>`) escolhe o que gravar quando o campo fica em branco: `null` (padrão), `zero` ou `empty`.

### Correções

- **Campos:** salvar um formulário com campo numérico em branco falhava com "Incorrect integer value" no MySQL/MariaDB e gravava lixo silencioso no SQLite (a linha aparecia em filtros de "maior que"). O campo vazio agora grava vazio (NULL) na coluna.

### Atenção

- **Campos:** se você aponta um campo numérico para uma coluna de TEXTO que não aceita vazio (`NOT NULL`), o salvamento em branco passa a ser recusado pelo banco — antes gravava texto vazio. Use `empty-as="empty"` nesse campo para manter o comportamento antigo.

## [5.66.1] — 2026-09-09

### Correções

- **Campos:** salvar um formulário com campo de data, data/hora ou hora em branco falhava com "Incorrect date value" no MySQL/MariaDB. O campo vazio agora grava vazio (NULL) na coluna.

## [5.66.0] — 2026-09-09

### Novidades

- **PDV:** ao lado do campo de código de barras há um botão que abre o catálogo de produtos, para escolher pelo nome quando não há leitor à mão.

### Melhorias

- **PDV:** o catálogo de produtos passa a vir ligado e a responder ao `F2` que a legenda do rodapé sempre anunciou como "Produto". Para desligar, use `product-picker="false"`.

### Correções

- **PDV:** quando o navegador bloqueia a impressão (pré-visualização do MadBuilder, por exemplo), o botão Imprimir não fazia nada. Agora o cupom aparece na tela com um aviso.

## [5.65.1] — 2026-09-09

### Correções

- **Tema:** no tema escuro, a Frente de Caixa (`<mad-pdv>`) aparecia com todos os cartões brancos e o texto claro por cima, praticamente ilegível. Cartões, carrinho, formas de pagamento e botões agora seguem o tema. Atualize o framework.
- **Tema:** no tema escuro, os avisos (toasts), o calendário do `<mad-period-monthyear>` e os nós do `<mad-wf-map>` ficavam com fundo branco. Todos passam a acompanhar o tema.
- **Tema:** textos secundários de gráficos, tabela dinâmica, upload de vários arquivos e das listas vazias de grid e detalhe não recebiam cor nenhuma e saíam com a cor do bloco em volta. Agora usam o cinza de apoio do tema.
- **Campos:** `<mad-badge variant="error">` saía sem cor. Agora usa o vermelho de erro do tema.

## [5.65.0] — 2026-09-08

### Novidades

- **Modelo de dados:** o log de mudança de objeto voltou a ser automático. Adicione `use HasMadChangeLog` no model e toda criação, alteração e exclusão grava valor antigo → novo, coluna a coluna, na tela Logs → Alterações (equivale ao `TRACKCHANGES` do Adianti). Senha, token e campos ocultos do model entram mascarados (`***`); `MAD_CHANGE_LOG=false` desliga tudo. Atualize o framework.
- **Listagem (grid):** a tela Logs → Alterações ganhou o modo **Linha do tempo**: cada gravação vira um card com quem/quando/tela e um diff coluna a coluna (valor antigo riscado → valor novo). O mesmo visual está disponível como `<mad-change-timeline table="…" :pk="…">` para uma aba "Histórico" em qualquer formulário.

### Correções

- **Listagem (grid):** nas telas Logs → Alterações e Logs → SQL, o botão de trace abria o painel lateral vazio. Agora o trace aparece. Atualize o framework.

## [5.64.0] — 2026-09-08

### Novidades

- **Banco de dados:** apps em MySQL/MariaDB aceitam conexão com certificado SSL/TLS (CA do servidor e, opcionalmente, certificado e chave do cliente), como exigem bancos gerenciados da DigitalOcean e similares. Configure no painel Multi-tenancy & Banco do MadBuilder ou pelas chaves `DB_MAD_SSL_CA`, `DB_MAD_SSL_CERT`, `DB_MAD_SSL_KEY` e `DB_MAD_SSL_VERIFY` no `.env`. Atualize o framework.

## [5.63.1] — 2026-09-08

### Correções

- **Formulários:** num detalhe do formulário (a lista com "Adicionar"), as linhas recém-adicionadas apareciam em branco na listagem — os valores só reapareciam ao clicar em Editar ou depois de salvar e reabrir a tela. Republique o projeto para aplicar.

## [5.63.0] — 2026-09-07

### Novidades

- **Layout:** novo componente `<mad-image>` para exibir imagens do projeto (enviadas pelo editor em Novo arquivo → Imagem) com tamanho, ajuste, cantos arredondados e alinhamento. Atualize o framework.

## [5.62.1] — 2026-09-07

### Correções

- **Relatórios:** a exportação para PDF, CSV e Excel agora respeita as colunas selecionadas na listagem, incluindo os totais gerais e por grupo. Atualize o framework.

## [5.62.0] — 2026-09-07

### Novidades

- **Dashboards:** consultas por intervalo aceitam datas brasileiras ou ISO, respeitam as regras base do próprio dashboard e os filtros de empresa e unidade, e permitem comparar períodos de igual duração. Atualize o framework.

### Melhorias

- **Campos:** o seletor de período permite aplicar ou limpar as duas datas de uma vez, validando ordem e limites antes da alteração. Atualize o framework.

## [5.61.0] — 2026-09-07

### Novidades

- **Dashboards:** `<mad-kpi-card>` passa a calcular o valor e a variação em relação ao período anterior sozinho. Informe `model`, `field` e `total` (ou `:current-query` e `:compare-query`) e a seta com o percentual aparece automaticamente, junto com `format` para moeda, percentual ou número.
- **Dashboards:** novo modo de comparação `compare-mode="mtd"`, que compara do dia 1 até hoje com o mesmo trecho do mês passado, alinhado por dia. Exige que o filtro de período use um campo de data.

### Melhorias

- **Dashboards:** dashboards com filtro de período por data abrem já com o mês atual (dia 1 até hoje) selecionado, em vez de vazios somando a tabela inteira. O botão Limpar volta para esse mesmo padrão.
- **Dashboards:** com a depuração ligada, o `<mad-kpi-card>` mostra também o SQL do período de comparação, não só o do período atual.

### Correções

- **Dashboards:** o `KPI Compare` montado pelo editor visual quebrava a página do dashboard com erro de método inexistente ao calcular o período anterior. Agora renderiza normalmente. Atualize o framework.

## [5.60.0] — 2026-09-06

### Melhorias

- **Upload:** apps passam a receber a configuração de armazenamento das propriedades do projeto, inclusive ao sincronizar o Teste Online. Republique apps existentes para aplicar.

## [5.59.3] — 2026-09-05

### Correções

- **Formulário:** registros salvos com empresa ou unidade em branco podiam desaparecer das listagens. O cadastro agora mantém o vínculo correto ao criar e editar. Atualize o framework.

## [5.59.2] — 2026-09-05

### Correções

- **Responsividade:** cabeçalho, menus, listas, paginação e formulários se adaptam a celulares; o botão de ações do cabeçalho também passa a abrir e fechar corretamente.

## [5.59.1] — 2026-09-05

### Correções

- **Tema:** o seletor deixa de acrescentar temas não configurados no projeto e fica oculto quando há somente uma opção. Republique o projeto para aplicar.
- **Autenticação:** a tela de login passa a carregar as cores e personalizações do tema padrão do projeto. Republique o projeto para aplicar.

## [5.59.0] — 2026-09-04

### Novidades

- **Layout:** abas internas: cada item de menu abre uma aba (como no Beto v4) e o que a tela abre por dentro (Novo, Editar, voltar) fica na mesma aba. Trocar de aba atualiza a URL, o menu e a trilha de navegação; as abas voltam no F5. Ative com `MAD_USE_TABS=1` (`MAD_STORE_TABS=0` desliga a restauração). Desligado, nada muda.

### Melhorias

- **Layout:** aba que abre uma tela indisponível (rota morta, sem permissão) fecha sozinha com aviso, em vez de ficar pendurada como "404".

## [5.58.0] — 2026-09-04

### Novidades

- **Autenticação:** nova tela de login em tela dividida (variante 6): marca, destaques do sistema e selo de acesso à esquerda; formulário à direita com "Lembrar de mim", "Redefinir senha" e aviso de privacidade. Ative com `preset.login: "6"` no tema ou `MAD_LOGIN_VARIANT=6`. Textos e destaques vêm de `login.headline`, `login.features`, `login.badge`, `login.terms`, `login.developedBy` e `login.contactAdmin` no tema.
- **Tema:** novo tema "ERP" para o sistema: trilha de módulos na cor da marca com rótulos, painel de módulo recolhível e barra superior enxuta com trilha de navegação e busca. Ative com `MAD_THEME=erp` ou pelo seletor "Tema" no cabeçalho, que agora lista sempre "Padrão" e "ERP".
- **Tema:** cor da marca configurável por `MAD_BRAND_COLOR` e `MAD_ACCENT_COLOR` (ou `layout.colors.primary`/`accent` no tema). Botões, destaques, badges, trilha lateral e o degradê do login seguem a cor; o contraste dos ícones da trilha é calculado automaticamente.
- **Layout:** barra fina de progresso no topo durante a troca de tela, em todos os temas.

## [5.57.1] — 2026-09-04

### Correções

- **Campos:** o tamanho máximo e a proporção de recorte configurados nos campos de imagem e de assinatura passam a valer no app; antes ficavam sempre no padrão.
- **Campos:** propriedades escritas com hífen (`display-mask`, `name-start`, `date-format`, `active-icon`) eram ignoradas nos campos de data, de período, no editor de texto, na linha do tempo e na árvore. Agora valem.

## [5.57.0] — 2026-09-04

### Correções

- **Listagens:** numa tabela cuja chave primária não se chama `id`, os botões Editar e Excluir da linha agiam no registro errado — ou em nenhum. Agora seguem a chave real da tabela.
- **Formulários:** em tabelas com chave primária de nome próprio, o formulário abria em branco ao clicar em Editar na listagem.
- **Formulários:** os itens de uma lista de detalhe eram apagados e recriados a cada gravação quando a tabela filha tinha chave primária de nome próprio, perdendo colunas que não apareciam na lista. Agora as linhas existentes são atualizadas no lugar.

### Atenção

- **Formulários:** ao gravar uma lista de detalhe, uma linha só é atualizada se pertencer ao registro aberto. Linha de outro registro passa a ser tratada como nova, nunca reaproveitada.

## [5.56.2] — 2026-09-03

### Correções

- **Formulário:** erro de validação em campo que não está na tela agora aparece no aviso ao salvar. Antes o formulário só dizia "Corrija os erros antes de continuar", sem indicar o campo.

## [5.56.1] — 2026-09-02

### Correções

- **Listagem (grid):** em telas com mais de um grid (mestre/detalhe, abas), a linha inserida ou removida por uma ação aparecia no grid errado.
- **Listagem (grid):** a linha atualizada por uma ação não some mais nem fica em branco quando o registro não é encontrado.

## [5.56.0] — 2026-09-02

### Novidades

- **Documento (PDF):** páginas de documento ganham URL própria (`/app/docs/{slug}/{id}`), com o mesmo controle de acesso das demais telas. Antes, abrir o documento pelo `<mad-nav>` dava erro 404.

## [5.55.0] — 2026-09-01

### Correções

- **Documentação:** a busca do portal (Cmd+K) não abria. Agora funciona, ignora acentos, realça o termo encontrado e aceita navegação por setas e Enter.

## [5.54.5] — 2026-09-01

### Correções

- **Reatividade (MadWire):** botão com `mad:loading` mostrava o texto normal e o de carregamento ao mesmo tempo na primeira exibição após uma navegação.

## [5.54.4] — 2026-08-31

### Correções

- **Campos:** o modo "desenhar" do `<mad-signature-field>` não fazia nada ao tentar assinar; só o modo "digitar" funcionava.
- **Notificações:** telas com o componente legado `<mad-toast />` deixavam de exibir qualquer aviso (toast) dali em diante. O componente não é mais necessário e pode ser removido.

## [5.54.3] — 2026-08-31

### Correções

- **Dashboard:** um `@php(...)` de uma linha logo antes de `<mad-dash-filters>` quebrava a página inteira, sem nenhum erro apontando a causa.

## [5.54.2] — 2026-08-31

### Correções

- **Dashboard:** gráfico agrupado por um campo criado com apelido (alias) em JOIN falhava com erro de coluna inexistente.

## [5.54.1] — 2026-08-31

### Correções

- **Listagem (grid):** `=>` ou `->` dentro do valor de um atributo cortava a tag sem aviso: `:items="[1 => 'A']"` perdia os itens e `group-mask="{categoria->nome}"` mostrava "1" em todos os grupos.
- **Detalhe (mestre/detalhe):** o aviso de diagnóstico do `<mad-field-list>` derrubava a página inteira em vez de ajudar.

## [5.54.0] — 2026-08-26

### Melhorias

- **Banco de dados:** abrir o explorador de banco de um app com muitas tabelas grandes não faz mais contagem completa de linhas em cada tabela; a contagem passa a ser estimada e a leitura do schema fica muito mais rápida.

## [app-template] — 2026-08-25

### Correções

- **App gerado:** a aba do navegador, o cabeçalho das páginas públicas, a tela de login e os e-mails de cadastro e de redefinição de senha mostravam "Mini CRM" ou um texto de teste em vez do nome do app.
- **App gerado:** o manifesto PWA apontava para um ícone inexistente; agora usa o nome do app e o ícone enviado no projeto.

## [app-template] — 2026-08-24

### Novidades

- **App gerado:** a "Imagem de fundo do layout" definida nas Propriedades do Projeto passa a aparecer no app publicado.

### Correções

- **App gerado:** as personalizações da tela de login (imagens, textos, cores e variante) e os temas criados no MadBuilder eram ignorados pelo app publicado.
- **App gerado:** uma falha ao carregar os dados de referência deixava o app sem a senha do admin e com o menu vazio, sem erro visível; a conta admin e as permissões agora são garantidas.
- **App gerado:** usuário cuja página inicial apontava para uma tela inexistente recebia erro 404 logo após o login; agora abre uma página vazia.
- **App gerado:** trocar o favicon ou a logo passa a refletir na tela sem precisar limpar o cache do navegador.

## [5.53.1] — 2026-08-20

### Correções

- **Menu:** o menu superior não aparecia mesmo quando ligado. Agora é exibido como uma faixa abaixo do cabeçalho, no estilo do tema, com submenus e rolagem quando a lista transborda.
- **Listagem (grid):** campo de texto do filtro lateral não filtrava nada: aplicar o filtro devolvia a lista inteira.

## [5.53.0] — 2026-08-20

### Melhorias

- **Listagem (grid):** o filtro lateral em campo de texto passa a buscar por trecho (digitar "vend" encontra "Vendedor"). O operador pode ser definido por campo com `filter-op` (`=`, `!=`, `like`, `starts`, `ends`, `>`, `>=`, `<`, `<=`).

### Correções

- **Upload:** campo de imagem obrigatório reprovava o salvamento mesmo com o arquivo anexado ("O campo Foto é obrigatório"), e regras de tamanho reprovavam registros que nem tocaram no arquivo.
- **Menu:** a posição do menu (lateral, superior ou ambos) escolhida no MadBuilder não chegava ao app publicado: a barra superior aparecia sempre vazia e a lateral não podia ser desligada.
- **Listagem (grid):** coluna com o arquivo embutido (base64) estourava o layout da listagem; agora mostra a miniatura, e no PDF exportado sai o nome do arquivo.

## [5.52.0] — 2026-08-14

### Correções

- **Campos:** a prop `value` era ignorada em vários campos (número, texto, senha, hora, dinheiro, OTP, select, rádio e switch, entre outros): o campo aparecia vazio. O campo numérico deixa de mostrar "0" como placeholder.
- **Campos:** `<mad-input-field>`, `<mad-password-field>`, `<mad-cep-field>`, `<mad-cnpj-field>` e `<mad-dbentry-field>` descartavam atributos extras passados em `attrs` (`mad:change`, `@change`, `data-*`); agora são preservados.

### Atenção

- **Campos:** a precedência entre o valor do registro e a prop `value` foi unificada em todos os campos: vale o registro quando preenchido, senão `value`, senão vazio. Se você usava `value` para sobrepor o dado do registro em tela de edição, ajuste a tela.

## [5.51.1] — 2026-08-11

### Correções

- **Campos:** o botão "Câmera" do `<mad-image-field>` aparecia sem estilo, com o visual padrão do navegador.

## [5.51.0] — 2026-08-09

### Novidades

- **Listagem (grid):** coluna de arquivo ou imagem ganha os transformadores `file-avatar`, `file-thumb`, `file-link` e `file-gallery`; as miniaturas abrem numa galeria navegável com botão Baixar. No PDF sai o nome do arquivo.
- **Campos:** `<mad-checkbox-group-field>` e `<mad-dbcheckbox-group-field>` aceitam `as="button"`, `size="sm|lg"` e `break-items="N"`, com a mesma semântica do campo de rádio.

### Melhorias

- **Campos:** o campo de avatar foi redesenhado: a foto (96px) é o próprio controle, com "Trocar foto" ao passar o mouse, remoção no canto e dica curta em português.

### Correções

- **Formulário:** múltipla seleção com `mode="table"` não salvava as marcações e abria tudo desmarcado na edição, apagando as seleções no próximo salvar. `foreign-key` agora é opcional e derivada por convenção (`pessoa` → `pessoa_id`).
- **Upload:** arquivo enviado para uma pasta personalizada (`folder`) salvava, mas o preview voltava erro 403 e a imagem aparecia quebrada.

## [5.50.4] — 2026-08-10

### Novidades

- **Dashboard:** o app pode registrar um hook que recebe os filtros globais do dashboard não consumidos pelo widget e os aplica ao escopo dos dados, re-agregando gráficos e KPIs.

## [5.50.3] — 2026-08-09

### Correções

- **Dashboard:** filtro global criado direto no gerenciador de dashboards era ignorado pelos widgets; agora é aplicado.

## [5.50.2] — 2026-08-09

### Melhorias

- **Dashboard:** os filtros sugeridos passam a oferecer as opções reais dos dados (coluna de texto com poucos valores vira lista de seleção), e filtrar por uma coluna do resultado agora funciona nos widgets agregados.

## [5.50.1] — 2026-08-09

### Novidades

- **Dashboard:** filtros sugeridos automaticamente a partir dos parâmetros do widget (mês vira lista 1-12, UF vira as 27 UFs); basta clicar para adicionar.

## [5.50.0] — 2026-08-09

### Novidades

- **Dashboard:** a tela Meus Dashboards ganha filtros globais persistidos, com vínculo filtro→parâmetro por widget, e edição de aparência do widget (unidade, cores, orientação, valor e rótulo central, nota).

## [5.49.2] — 2026-08-09

### Melhorias

- **Dashboard:** pedir um "dashboard completo" à IA passa a gerar pelo menos 8 widgets variados, cruzando dimensões e com títulos que indicam o recorte.

### Correções

- **Dashboard:** KPIs de widget mostravam número cru; agora formatam em pt-BR (66983.6 vira "66.983,60") e moeda vira "R$ …".

## [5.49.1] — 2026-08-08

### Correções

- **Dashboard:** a construção de um dashboard completo pela IA parava antes de salvar por estourar o limite de etapas.

## [5.49.0] — 2026-08-08

### Novidades

- **Chat:** widgets de BI salvos pelo agente podem usar uma consulta de ferramenta em vez de SQL, respeitam as permissões de quem visualiza e aceitam filtros (mês, UF) na tela "Meus Dashboards".
- **Chat:** o agente monta um dashboard persistente a partir dos widgets salvos; o layout pode ser ajustado no editor de grade da tela.

## [5.48.0] — 2026-08-08

### Melhorias

- **Chat:** ao terminar uma análise, o agente oferece os próximos passos como chips clicáveis, em vez de uma pergunta escondida no fim do texto.

## [5.47.0] — 2026-08-08

### Melhorias

- **Chat:** o copiloto do Mad Coding Plan não trava mais: resposta que anuncia uma ação sem executá-la, turno vazio, repetição da mesma chamada e transmissão parada são detectados e retomados.

## [5.46.1] — 2026-08-08

### Correções

- **Chat:** em tabelas agrupadas, valores numéricos que chegavam como texto ficavam de fora do subtotal e do total.

## [5.46.0] — 2026-08-08

### Novidades

- **Chat:** tabelas do chat aceitam agrupamento por coluna, com contagem por grupo, subtotais e total geral formatados em pt-BR.

## [5.45.0] — 2026-08-08

### Novidades

- **Chat:** quando falta um parâmetro-chave (período, unidade, recorte), o agente pergunta com opções clicáveis em vez de assumir um valor.

## [5.44.0] — 2026-08-08

### Novidades

- **Chat:** cinco visualizações novas: barras multi-série (agrupadas ou empilhadas), dispersão, mapa de calor, combinado barras + linha com eixo duplo e mapa do Brasil por UF.

## [5.43.0] — 2026-08-08

### Novidades

- **Chat:** favoritos do chat embutido passam a funcionar: salvar, listar, remover e reexecutar um bloco salvo sem consultar a IA de novo.

## [5.42.0] — 2026-08-08

### Novidades

- **Chat:** o copiloto embutido pode rodar com ferramentas pelo Mad Coding Plan, executando as consultas dentro do próprio app.
- **Chat:** o chat embutido passa a expor a lista de ferramentas disponíveis (somente leitura, filtradas por permissão) e a execução unitária, para integrações no cliente.

### Correções

- **Chat:** o chat respondia pela empresa ou filial errada; o contexto de empresa/filial de quando o token foi emitido agora vale na resposta.
- **Chat:** em PostgreSQL, o chat embutido falhava com "Token MCP ausente" porque não conseguia emitir tokens.
- **Banco de dados:** conexões adicionais de modelo de dados não apareciam no Database Manager, e a chave dele deixa de nascer presa à conexão padrão.

## [5.41.0] — 2026-08-03

### Correções

- **Campos:** com auto-criação de cidade pelo CEP, o combo de cidade mostrava o número do registro (ou ficava na primeira opção) em vez do nome; agora o nome aparece corretamente.

## [5.40.3] — 2026-08-03

### Correções

- **Campos:** `mask="cpfcnpj"` apagava o campo ao digitar o 12º dígito, e o cursor pulava para o fim a cada tecla em CNPJ, inclusive na planilha.

## [5.40.2] — 2026-08-03

### Correções

- **Campos:** máscara e força de digitação passam a ligar em qualquer campo inserido na tela, venha de drawer, aba, atualização reativa ou HTML injetado pelo próprio app.

## [5.40.1] — 2026-08-03

### Correções

- **Campos:** `mask` e `force-case` não funcionavam em telas abertas por navegação, drawer, modal ou aba, só ao abrir a URL direto. Busca e `select-check` também não iniciavam em drawer e modal.

## [5.40.0] — 2026-08-02

### Novidades

- **Detalhe (mestre/detalhe):** `<mad-field-list-column type="text">` aceita `mask`, `strip-mask`, `force-case`, `icon`, `icon-color`, `icon-side`, `max-width`, `maxlength` e `toggle-password` (texto, e-mail, telefone e senha); `strip-mask` grava sem máscara sozinho.

### Correções

- **Detalhe (mestre/detalhe):** linha nova do `<mad-field-list>` não recebia máscara, e o valor mascarado na tela divergia do valor guardado na linha (afetava cálculo, `on-change` e o salvamento).

## [5.39.0] — 2026-08-02

### Correções

- **Campos:** `height` no `<mad-textarea-field>` não fazia nada; agora a altura vale (número puro em px, `calc()` aceito).

## [5.38.0] — 2026-08-01

### Novidades

- **PDV:** `customer-order-by` aceita direção (`nome desc`); valor malformado aparece no painel de erro de configuração.

### Correções

- **Combo:** a direção ASC/DESC de `order` nunca ordenava nos combos de banco (`dbcombo`, `dbradio`, `dbcheckbox-group`, `dbselect-check`, `dbsort-list`, `dbunique-search`, `dbmulti-search`), nem na cascata nem na busca.
- **Detalhe (mestre/detalhe):** a direção de ordenação da coluna `type="dbcombo"` do `<mad-field-list>` era descartada.

## [5.37.0] — 2026-07-31

### Novidades

- **Campos:** `<mad-cnpj-field>` ganhou a resolução de cidade/estado que o builder já oferecia, com os mesmos props do CEP (`city-model`, `state-create` etc.).
- **Campos:** `city-scope-by-state` restringe a busca da cidade ao estado resolvido, e a auto-criação de cidade/estado pode ser ligada por projeto na configuração do app.

### Correções

- **Campos:** a auto-criação de cidade/estado falhava em silêncio (combo vazio) quando faltava coluna obrigatória; agora o erro é informado. Estado criado sem a cidade não fica mais órfão.
- **Campos:** a busca de cidade/estado existente podia devolver o registro de outra empresa/filial; agora respeita o escopo e reaproveita registro excluído quando existir.
- **Campos:** a prop `database` do CEP/CNPJ era ignorada; a cascata estado→cidade funciona com `city-target` customizado; com dois formulários na mesma página, o preenchimento ia para o primeiro.

## [5.36.0] — 2026-07-31

### Novidades

- **App gerado:** o app pode ser servido sob um prefixo de caminho (ex.: `/mini-crm`), não só na raiz do domínio; CSS, JS, fontes e notificações resolvem corretamente. Mantenha o `DirectorySlash On` do Apache.

## [5.35.6] — 2026-07-31

- Manutenção interna, sem mudança visível.

## [5.35.5] — 2026-07-31

- Manutenção interna, sem mudança visível.

## [5.35.4] — 2026-07-31

- Manutenção interna, sem mudança visível.

## [5.35.3] — 2026-07-31

- Manutenção interna, sem mudança visível.

## [5.35.2] — 2026-07-31

### Melhorias

- **PDV:** a documentação passa a avisar que `<mad-pdv-payment>` e `<mad-pdv-column>` não podem ser condicionados com `@if`; condicione pelos atributos (`:gera-titulo="$cond"`).

## [5.35.1] — 2026-07-31

### Correções

- **PDV:** o catálogo de produtos não adicionava o item ao clicar nem virava a página, e o bloco de parcelamento do cliente não aparecia.

## [5.35.0] — 2026-07-31

### Novidades

- **Combo:** `search-columns` em `<mad-dbunique-search-field>` e `<mad-dbmulti-search-field>` separa as colunas pesquisadas do rótulo exibido; a busca também aceita o termo só com dígitos (CNPJ, telefone).

## [5.34.0] — 2026-07-31

### Novidades

- **PDV:** venda a prazo no caixa: `<mad-pdv-payment gera-titulo sacado="cliente" max-parcelas="12">` oferece parcelamento com prévia de datas e valores e grava as parcelas em contas a receber junto com a venda.

## [5.33.0] — 2026-07-31

### Novidades

- **PDV:** `transform-target="stored"` faz a transformação da coluna valer no valor gravado, e `affects="price"` deixa ela alterar o preço unitário (promoção, acréscimo por forma). Transformação com erro mantém o preço original.

## [5.32.0] — 2026-07-31

### Novidades

- **PDV:** `<mad-pdv-column mode="input" item-field="vendedor">` cria uma célula editável por item (vendedor, observação, número de série), validada no servidor e gravada na tabela de itens.
- **PDV:** bipar o mesmo produto com valores de entrada diferentes mantém linhas separadas; `merge-ignore` tira uma coluna da comparação e `merge-lines="off"` desliga a fusão.

### Correções

- **PDV:** venda em espera retomada podia colocar valores digitados na linha errada.

## [5.31.0] — 2026-07-31

### Novidades

- **PDV:** `<mad-pdv-column>` permite escolher as colunas do carrinho, com `field` (inclusive caminho por relacionamento, `{categoria->nome}`), `label`, `width`, `align`, `slot` e `transform`. Sem declarar, o conjunto padrão continua.

## [5.30.0] — 2026-07-31

### Novidades

- **PDV:** catálogo de produtos navegável para quem não tem leitor: botão na toolbar ou `F3` abre a lista com paginação e busca por texto. Props `product-picker`, `product-picker-hotkey` e `product-picker-page-size` (máx. 60).

## [5.29.0] — 2026-07-31

### Melhorias

- **PDV:** no pagamento composto, a lateral mostra o total "Pago" além do restante, cada entrada exibe o próprio troco e `Esc` desfaz a última entrada.

## [5.28.2] — 2026-07-31

### Correções

- **PDV:** todos os preços no dropdown de busca de produto apareciam como R$ 0,00.

## [5.28.1] — 2026-07-31

### Correções

- **PDV:** as props `price-database`, `stock-database`, `sale-database`, `item-database`, `payment-database` e `customer-database` eram ignoradas; a conexão declarada agora vale.

## [5.28.0] — 2026-07-31

### Correções

- **Detalhe (mestre/detalhe):** `width` (ou `size`) em `<mad-detail-form mode="drawer">` era ignorado e a gaveta abria sempre em 420px; aceita `sm|md|lg|xl|full` ou medida livre (`70%`, `820px`).

## [5.27.0] — 2026-07-31

### Novidades

- **PDV:** desconto em R$ ou %: `discount-input` aceita `money` (padrão), `percent`, `both` (botão R$/% no campo, que converte o valor digitado) ou `off` (desliga o desconto). Em percentual, uma dica mostra o valor em dinheiro.

## [5.26.1] — 2026-07-31

### Melhorias

- **PDV:** produto sem preço cadastrado avisa "Produto sem preço cadastrado" em vez de "Produto não encontrado"; na finalização, itens que perderam o preço são removidos do carrinho com aviso.

## [5.26.0] — 2026-07-31

### Novidades

- **PDV:** preço e estoque podem vir de tabelas relacionadas (preço com vigência, saldo por depósito) com `price-model`, `price-key`, `price-where`, `price-order`, `stock-model`, `stock-key` e `stock-where`; sem elas, tudo segue como antes.
- **PDV:** com saldo por depósito, a baixa de estoque é feita na linha do depósito certo; linha duplicada de saldo aborta a venda em vez de baixar mais de uma vez.

## [5.25.1] — 2026-07-31

- Manutenção interna, sem mudança visível.

## [5.25.0] — 2026-07-31

### Novidades

- **PDV:** `<mad-pdv>` ganha o caixa completo no navegador: scan bar com multiplicador (`3*`), formas de pagamento com troco (`allow-change`), atalhos F2/F4/F6/F8/F10, segurar e retomar venda, CPF na nota e impressão de cupom 58/80mm.

## [5.24.2] — 2026-07-30

### Novidades

- **PDV:** `<mad-pdv>` agora localiza produtos por código de barras ou busca e finaliza a venda validando preço, desconto, CPF/CNPJ e pagamentos no servidor, sem deixar o estoque negativo.
- **PDV:** venda enviada duas vezes não é duplicada; qualquer erro desfaz a venda inteira e mantém o carrinho. Há ganchos para plugar a emissão fiscal após a venda.

## [5.24.1] — 2026-07-30

### Novidades

- **PDV:** a tela do `<mad-pdv>` ganha barra de leitura, carrinho, totais, cliente, pagamentos com troco, vendas em espera e cupom não fiscal.
- **PDV:** configuração incompleta mostra um painel listando as pendências em vez de tela em branco; sem formas de pagamento declaradas, valem as quatro padrão.

## [5.24.0] — 2026-07-30

### Novidades

- **PDV:** nova tag `<mad-pdv>`, com `<mad-pdv-payment>` e `<mad-pdv-action>`, para telas de frente de caixa. Sub-tag desconhecida gera aviso em vez de quebrar a tela. Textos em quatro idiomas.

## [5.23.1] — 2026-07-30

### Correções

- **Campos:** props de dimensão (`width`, `height`, `size`, `max-width`, `max-height`) com valor numérico passam a valer em drawer, modal, skeleton, transporter, checklist, imagem, assinatura, avatar, pivot e gráficos.
- **Listagem (grid):** coluna de `<mad-grid>` e `<mad-detail-form>` com `width` numérico perdia a largura no cabeçalho.

## [5.23.0] — 2026-07-29

### Correções

- **Campos:** `width` e `max-width` numéricos (ex.: `width="200"`) não funcionavam em nenhum campo de formulário, que ficava no tamanho automático.
- **Planilha:** `<mad-sheet-col width="140">` perdia a largura da coluna.
- **Listagem (grid):** coluna definida por configuração perdia a largura na exportação em PDF/HTML.
- **Campos:** valor de dimensão não permite mais injetar estilos arbitrários no campo.

## [5.22.0] — 2026-07-29

### Melhorias

- **Layout:** toda prop de dimensão (`width`, `height`, `gap`, `template`) segue a mesma regra: número vale como pixels, unidade explícita é respeitada e valor irreconhecível é ignorado sem quebrar o estilo.

### Correções

- **Formulário:** `template="140 1fr"` em `<mad-form-grid>` empilhava todos os campos numa coluna; uma largura mal escrita agora afeta só a própria coluna.
- **Listagem (grid):** largura de coluna com valor numérico em texto era ignorada em grids montadas em PHP.
- **Dashboard:** `height="300px"` em `<mad-chart>`, `<mad-db-chart>` e no card do kanban perdia a altura.

## [5.21.1] — 2026-07-29

### Correções

- **Detalhe (mestre/detalhe):** `width` numérico numa coluna de `<mad-field-list>` empilhava o componente inteiro. Agora `140` vale como `140px`; largura irreconhecível afeta só a própria coluna e gera aviso.

## [5.21.0] — 2026-07-29

### Novidades

- **Campos:** suporte ao CNPJ alfanumérico (Receita Federal, julho/2026): `<mad-cnpj-field>` aceita letras na digitação, inclusive no celular, e validação, formatação, consulta e células de `<mad-sheet>` reconhecem o novo formato.

### Melhorias

- **Campos:** a consulta de CEP/CNPJ passa a usar a API da plataforma com o token do projeto e exige plano ativo; sem plano, o campo exibe a mensagem do servidor.
- **Campos:** consulta de CEP que falha responde em até 12 segundos, em vez de deixar o campo carregando por 30.

### Correções

- **Campos:** `<mad-cep-field>` e `<mad-cnpj-field>` haviam parado de consultar em todos os ambientes, com o erro "Configuração da API de CEP ausente".
- **Layout:** o atalho da Central de Comando no cabeçalho voltou a aparecer para administradores com permissão em apps de produção.

## [5.20.0] — 2026-07-29

### Melhorias

- **Tema:** a ordem das camadas flutuantes (dropdown, popover, seletor, carregando) passa a vir de variáveis de tema, facilitando ajustes em temas personalizados.

### Correções

- **Combo:** a lista de um combo dentro de `<mad-quick-form>` abria atrás do popover e não aparecia; o mesmo valia para menu de ações da grid, autocomplete e outras camadas flutuantes.

## [5.18.2] — 2026-07-29

### Correções

- **Central de Comando:** os botões "Aplicar menus", "Aplicar permissões", "Atualizar framework" e "Ver diff" não faziam nada ao clicar. Aplicar código também falhava em servidores com funções de shell desabilitadas.
- **Central de Comando:** o card Permissões dizia "em dia" com telas novas pendentes; agora cada programa novo ganha selo "novo" e grupos de módulo também abrem. Cards nunca executados mostram "Nunca executado".
- **Central de Comando:** a atualização automática gravava as permissões novas mas não as aplicava, deixando telas novas com acesso negado.

## [5.18.1] — 2026-07-29

### Correções

- **Combo:** combo dentro de `<mad-quick-form>` abria com a lista desatualizada; um registro criado na mesma tela não aparecia. A lista agora é recarregada ao abrir.

## [5.18.0] — 2026-07-28

### Novidades

- **Listagem (grid):** `filter-order` (`asc` ou `desc`) define a direção das opções do filtro de coluna; antes `filter-order-by` era sempre crescente.
- **Listagem (grid):** `<mad-col-filter>` passa a aceitar `placeholder` e `order`.

### Correções

- **Listagem (grid):** `filter-placeholder` era ignorado nos filtros `select`, `dbcombo`, `bool`, `multi` e `dbsearch`. Apps que já tinham a prop nesses tipos passam a exibi-la.
- **Listagem (grid):** `filter-database` em filtro `dbcombo`/`multi` não tinha efeito; opções e rótulos vinham da conexão padrão.

## [5.17.1] — 2026-07-28

### Correções

- **Combo:** combo dentro de `<mad-quick-form>` vinha como seleção nativa, sem busca nem teclado; clicar numa opção fechava o formulário, `Esc` fechava tudo e a lista abria atrás do popover.

## [5.17.0] — 2026-07-28

### Novidades

- **Combo:** "Cadastrar novo" fecha o ciclo: o formulário de destino pode devolver o registro criado ao combo de origem, que o seleciona e fecha o drawer. O termo buscado já vem preenchido.
- **Reatividade (MadWire):** a resposta de uma ação pode acrescentar uma única opção a um combo e selecioná-la, sem recarregar a lista inteira.

### Correções

- **Combo:** recarregar combo não funcionava em seleção múltipla (`select-check`, `dbselect-check`, `multi-search`, `dbmulti-search`) e podia atingir o combo errado quando um drawer repetia o campo.

## [5.16.0] — 2026-07-28

### Correções

- **Rotas:** clique no card do `<mad-kanban>`, no nó do `<mad-org-chart>`, no `<mad-transporter>` e o `action` do `<mad-input-field>` davam 404 em telas com rota amigável.

## [5.15.1] — 2026-07-28

### Correções

- **Combo:** o botão "Cadastrar novo" do bloco sem resultados dava 404 quando o formulário de destino usa rota amigável. Vale para dbcombo, select, db-search, multi-search e select-check.

## [5.15.0] — 2026-07-28

### Novidades

- **Rotas:** cada método de uma página pode ter caminho próprio (ex.: `/clientes/aprovar`), como o editor já mostrava; as rotas `/app/{slug}/{metodo}` continuam válidas. Ao declarar à mão, registre antes da rota da classe.

## [5.14.0] — 2026-07-28

### Novidades

- **Formulário:** `color` no `<mad-btn>` passa a colorir o ícone (`icon` e `iconEnd`); o editor já oferecia "Cor do ícone" e o valor era ignorado. Valores inválidos são descartados.

## [5.13.1] — 2026-07-28

### Correções

- **Rotas:** `navigate="Classe::onShow()"` (método sem parâmetro, como o editor grava) gerava 404 no `<mad-btn>` e não fazia nada em grid, field-list e tree.

## [5.13.0] — 2026-07-28

### Novidades

- **Formulário:** `<mad-btn>` ganha `label` (texto ao lado do ícone) e `confirm` (pergunta antes de executar a ação); antes as duas props eram ignoradas. Com `variant="danger"` o diálogo sai em vermelho.

## [5.12.1] — 2026-07-28

### Correções

- **Detalhe (mestre/detalhe):** coluna com caminho de relacionamento (`field="{cidade->estado->pais->nome}"`) vinha vazia em `<mad-detail-form>` e `<mad-field-list>`; funcionava só na grid. O valor é só exibição e não entra no salvar da linha.

## [5.12.0] — 2026-07-28

### Novidades

- **Listagem (grid):** `filter-type` traz 10 tipos de filtro de coluna (`text`, `select`, `dbcombo`, `dbsearch`, `multi`, `date`, `date-range`, `number`, `number-range`, `bool`), com `filter-model`, `filter-display`, `filter-order-by`, `:filter-filters`, `filter-min-length` e `filter-true`/`filter-false`.
- **Listagem (grid):** o mesmo filtro pode ser declarado com a tag filha `<mad-col-filter type="dbcombo" model="Estado" />` ou na forma fluente em PHP; corpo livre continua vencendo o `type`.

### Melhorias

- **Listagem (grid):** opções de filtro deixaram de recarregar a cada render, e o rótulo do filtro ativo sai numa consulta só.

### Correções

- **Listagem (grid):** `<mad-col-filter>` com valor contendo `>` (ex.: `field="{estado->nome}"`) perdia os atributos seguintes; `filter-opts="A:Ativo|I:Inativo"` sem bind PHP gerava erro.

## [5.11.1] — 2026-07-28

### Correções

- **Listagem (grid):** `filter="select"` e `filter="date"` filtravam como texto parcial: status `A` casava qualquer nome com a letra. O operador agora vem da declaração da coluna; quem dependia do antigo declara `filter-op="like"`.
- **Listagem (grid):** filtro com valor `0` (ex.: booleano "Não") era descartado.
- **Listagem (grid):** filtro só aceita colunas que declararam filtro e operadores conhecidos; antes operador inválido filtrava por outra coisa em silêncio.
- **Listagem (grid):** coluna chamada `total` com filtro ativo bagunçava o rodapé de paginação.

## [5.11.0] — 2026-07-28

### Correções

- **Listagem (grid):** `<mad-grid-filters>` (e os pares de kanban, calendário e gantt) escrito dentro do componente que filtra não aparecia na tela; agora funciona igual à forma fora, inclusive com `style="sidebar-*"`.

## [5.10.0] — 2026-07-28

### Novidades

- **Detalhe (mestre/detalhe):** `<mad-field-list>` ganha cabeçalho de dois níveis com `<mad-field-list-group label="...">` e `hint` por coluna (tooltip no cabeçalho). Conteúdo não reconhecido dentro da tag gera aviso em vez de sumir.

### Correções

- **Detalhe (mestre/detalhe):** `<mad-field-list>` sem atributos não compilava e a tela quebrava com "components.field-list-column not found".
- **Detalhe (mestre/detalhe):** duas colunas de `<mad-field-list>` ou `<mad-detail-form>` viravam uma quando a primeira não era self-closing; `<mad-color-field>` solto no `<mad-detail-form>` virava coluna fantasma.

## [5.9.1] — 2026-07-27

### Correções

- **Rotas:** `navigate` e `target` aceitam valor dinâmico (`:navigate="$expr"` ou `{{ $expr }}`); cards e atalhos gerados dentro de `@foreach` abriam um link morto. Nessa forma, informe o método com `method="…"`.

## [5.9.0] — 2026-07-25

### Novidades

- **Comentários e anexos:** nova prop `confirm-remove` em `<mad-comments>`, `<mad-attachments>` e `<mad-db-blocks>` pede confirmação antes de apagar um item. Sem valor usa a mensagem padrão; com texto usa a sua. Desligada por padrão.

## [5.8.1] — 2026-07-25

### Correções

- **Comentários e anexos:** adicionar item em `<mad-comments>` ou `<mad-attachments>` respondia "Método não permitido: blockAdd" em telas sem configuração extra no controller.

## [5.8.0] — 2026-07-25

### Correções

- **Formulário:** referenciar outra tela com o módulo errado no `use` não derruba mais o Salvar (o registro era gravado e a tela mostrava erro). A tela é resolvida pelo nome; corrija a referência mesmo assim.
- **Formulário:** salvar apontando para uma tela que não existe mostra uma mensagem que explica como referenciá-la, em vez de erro de classe não encontrada.

## [5.7.0] — 2026-07-25

### Melhorias

- **Reatividade (MadWire):** relações já carregadas de um Model em prop pública são mantidas entre requisições; antes cada atualização da tela refazia a consulta ou falhava com lazy loading bloqueado. Só relações de primeiro nível.

## [5.6.0] — 2026-07-25

### Correções

- **Detalhe (mestre/detalhe):** falha ao carregar as linhas do detalhe (conexão instável, modelo não encontrado) abria a tela vazia e, ao salvar, apagava todos os filhos do registro. Agora nada é apagado nesse caso.
- **Upload:** no envio de vários arquivos, uma falha ao gravar o primeiro fazia o segundo herdar o caminho dele.

## [5.5.0] — 2026-07-25

### Correções

- **App gerado:** uma tela com erro de compilação (por exemplo, assinatura de método incompatível) derrubava o app inteiro com erro 500 e travava as migrações. Agora só a própria tela fica indisponível.

## [5.4.4] — 2026-07-24

### Correções

- **Upload:** com `name-column` informada, a coluna de convenção `original_name` também é preenchida; em tabelas com as duas colunas obrigatórias, o anexo não gravava.

## [5.4.3] — 2026-07-24

### Correções

- **Comentários e anexos:** o upload por item falhava em tabelas com colunas de arquivo obrigatórias; o arquivo agora é gravado junto com o registro, e vários arquivos mantêm a ordem escolhida.
- **Comentários e anexos:** `name-column` recebe o nome original do arquivo quando `original-name-column` não é informada; antes ficava vazia e o anexo não gravava.

## [5.4.2] — 2026-07-24

### Correções

- **Comentários e anexos:** `<mad-comments>` e `<mad-attachments>` sem `record-id` numa tela de detalhe não gravavam, porque a chave do registro pai saía vazia; o registro atual passa a ser identificado automaticamente.
- **Comentários e anexos:** em tela com formulário, o texto do comentário era descartado ao gravar e a linha ficava só com a referência ao registro pai.

## [5.4.1] — 2026-07-24

### Correções

- **Comentários e anexos:** `<mad-comments>` e `<mad-attachments>` mostravam a lista mas não o formulário; as props de formulário e upload da 5.4.0 eram ignoradas. `:editable="$expr"` também passa a respeitar a expressão.
- **App gerado:** atualizar o framework passa a recompilar as telas; antes o app continuava servindo a versão compilada antiga mesmo depois do upgrade.

## [5.4.0] — 2026-07-24

### Novidades

- **Comentários e anexos:** novas tags `<mad-comments>` e `<mad-attachments>`: lista de itens de um registro com formulário embutido, sem código no controller. Anexos já incluem upload, download e exclusão do arquivo.
- **Comentários e anexos:** `add-mode="inline"` mantém o formulário fixo na tela (`form-position="below|above"`) e o limpa após gravar.
- **Comentários e anexos:** upload por item em `<mad-db-blocks>` (`file-field`, `folder`, `path-column`): vários arquivos geram um registro cada, e excluir o item apaga o arquivo. Valem as mesmas regras de nome e extensão do formulário.
- **Comentários e anexos:** itens existentes podem ser editados com o mesmo formulário de inclusão, e `:preset-vars` entrega valores livres ao template do item.

## [5.3.1] — 2026-07-24

### Correções

- **Upload:** em `mode="table"`, a coluna de disco gravava o disco padrão do sistema em vez do realmente usado, e o arquivo não era encontrado para servir ou apagar.

## [5.3.0] — 2026-07-24

### Novidades

- **Upload:** `mode="table"` grava os metadados do arquivo (nome original, tamanho, tipo e disco) via `original-name-column`, `size-column`, `mime-column` e `disk-column`, ou por convenção quando a coluna existe. Tabelas com essas colunas obrigatórias não falham mais ao anexar.
- **Upload:** os arquivos enviados pelo formulário ficam acessíveis no controller, para gravação em destino fora do padrão.

## [5.2.0] — 2026-07-23

### Correções

- **Reatividade (MadWire):** um Model Eloquent em prop pública tipada causava erro 500 na atualização da tela; agora é mantido entre requisições. Relações precisam ser recarregadas a cada requisição.
- **Reatividade (MadWire):** estado incompatível com o tipo da prop (dados antigos, classe removida) é descartado com aviso em vez de derrubar a requisição.

## [5.1.0] — 2026-07-23

### Novidades

- **App gerado:** erro de servidor (500) em ações da tela abre um modal com a página de erro, o texto extraído e um Markdown pronto para colar no agente de IA; antes só aparecia no console do navegador. Detalhes só em modo debug.

## [5.0.0] — 2026-07-23

### Novidades

- **Detalhe (mestre/detalhe):** novas props por linha em `<mad-field-list>`: `disabled-when`, `readonly-when`, `required-when` e `visible-when`, com `{campo}` lendo o valor da própria linha.
- **Detalhe (mestre/detalhe):** `options` de coluna aceita mapa, lista valor-rótulo, JSON do editor visual ou forma compacta; antes uma string derrubava a tela.
- **Detalhe (mestre/detalhe):** `attrs` e `on-change` funcionam igual em todos os tipos de célula, e o seletor %/R$ do desconto respeita `disabled`.
- **App gerado:** o framework passa a usar versionamento semântico; esta é a versão base da geração Laravel/Eloquent.

## [v1.2.0-db-eloquent] — 2026-06-19

### Novidades

- **Listagem (grid):** exportação para XLSX e PDF passa a exigir autenticação, com link que expira.
- **Upload:** upload por linha em `<mad-field-list>` e `<mad-detail-form>`, vários arquivos gravados em tabela e download de arquivos armazenados no banco.
- **Permissões:** escopo de linha por usuário ou unidade no MCP, opcional e fechado por padrão.

### Melhorias

- **Listagem (grid):** filtros de coluna, subconsultas relacionais e ordenação são parametrizados e validados contra injeção de SQL; o mesmo vale para os campos de cor, grupo e valor dos gráficos.

### Correções

- **Formulário:** exclusão em cascata de registros em árvore (auto-referente) falhava com erro.
- **Comentários e anexos:** violação de unicidade ao gravar item é detectada e reportada corretamente.

### Atenção

- **App gerado:** camada de dados legada removida: models são Eloquent nativos, transações são as do Laravel e `:criteria`, `:query` e `:filters` recebem query builder. Adapte código próprio que usava as classes antigas.
- **Combo:** `dbselect` dá lugar a `dbcombo`, e carregar opções a partir de um model não recebe mais o argumento de conexão; remova-o das chamadas.

## [v1.1.0-correio] — 2026-06-14

### Novidades

- **Correio:** correio interno reescrito no estilo Gmail: pastas Caixa, Favoritos, Enviadas, Rascunhos, Arquivadas e Lixeira, rótulos, Cc, rascunhos, anexos, responder e responder a todos. Ler uma mensagem não a arquiva mais.
- **Correio:** lido, favorito e arquivado são individuais por destinatário, e novas mensagens chegam em tempo real (badge, aviso e lista) sem recarregar a página.
- **Chat:** chat interno em tempo real, com conversas privadas, reações e anexos, substituindo o chat baseado em Firebase.

### Melhorias

- **Correio:** cada usuário só enxerga mensagens de que participa; envio para destinatários fora da própria unidade é bloqueado no servidor, e o conteúdo das mensagens é sanitizado contra XSS.
- **App gerado:** conexões de banco passam a ser configuradas no padrão do Laravel, sem arquivos de configuração próprios do framework.

### Correções

- **Correio:** a janela de composição envia corretamente, a troca entre lista e leitura ficou confiável e o menu de mensagens do cabeçalho abre a caixa nova.
