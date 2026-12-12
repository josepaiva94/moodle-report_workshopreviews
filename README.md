# Revisões da turma · 2.2.1

**Class peer reviews** · Moodle Workshop 5.2 · [José Carlos Paiva](https://github.com/josepaiva94)

Compare reviews, moderate submissions, explain reviewer grades and export results.

[Guia em português](https://josepaiva94.github.io/moodle-report_workshopreviews/) · [English guide](https://josepaiva94.github.io/moodle-report_workshopreviews/en/) · [Demonstração](https://josepaiva94.github.io/moodle-report_workshopreviews/demo.html) · [Download ZIP](https://josepaiva94.github.io/moodle-report_workshopreviews/downloads/report_workshopreviews-2.2.1.zip)

Relatório para o Workshop do Moodle 5.2, testado em 5.2.6. Disponível em português de Portugal e inglês. Funciona com Avaliação acumulativa, Comentários, Número de erros, Rubrica e a estratégia opcional Avaliação acumulativa com justificações. Com outras estratégias lê os registos de avaliação padrão disponíveis e usa os identificadores dos critérios quando desconhece os enunciados.

## Instalação e acesso

Instale o ZIP em Administração do site → Módulos → Instalar módulos ou coloque a pasta `workshopreviews` em `public/report/`. Conclua a atualização do Moodle. A versão 2 criou a tabela `report_workshopreviews_reply` para as respostas dos autores. A versão 2.1 acrescenta `report_workshopreviews_mod` para o histórico de moderação e regista uma tarefa de sincronização. Mantenha o cron do Moodle ativo. Pode conservar a versão 2.0 da estratégia com justificações. Não é necessário alterar ficheiros do Moodle.

Abra **Revisões da turma** na navegação do Workshop ou em **Mais**. São necessárias as permissões `mod/workshop:view`, `mod/workshop:viewallsubmissions` e `mod/workshop:viewallassessments`. Os nomes respeitam as permissões `viewauthornames` e `viewreviewernames`. O resumo por estudante só identifica pessoas com ambas as permissões. O grupo selecionado inclui revisões em que autor e revisor pertencem a esse grupo. Com grupos separados, o docente sem acesso global só pode consultar grupos autorizados.

## Preparar e acompanhar

Na configuração, se ainda não houver trabalhos, a visão geral apresenta as instruções, os prazos, a estratégia e os critérios. Há atalhos para editar a atividade, experimentar a grelha e, se disponível, abrir a biblioteca. As ações dependem das permissões do docente.

Na **Visão geral**, cada indicador abre a lista correspondente. O painel atualiza os totais de 30 em 30 segundos enquanto estiver visível. Se os valores mudarem, use a ligação apresentada para atualizar as listas. A pesquisa por autor, revisor ou título e os filtros de critério e sinal abrangem as revisões e as exportações. Os totais referem-se ao grupo.

- Os participantes são os autores e revisores ativos elegíveis. As atribuições incluem autoavaliações. Uma revisão está concluída quando o Workshop tem uma nota interna para a avaliação, incluindo o valor zero.
- A meta inicial de **duas revisões por trabalho** é ajustável entre 1 e 30 para esta consulta e este plano. A cobertura conta as revisões concluídas por outras pessoas. As submissões de exemplo ficam de fora.
- A lista **Concluíram todas as revisões** inclui revisores com atribuições e sem pendências.
- **Verificar próxima fase** abre a confirmação do Moodle. Para quem pode consultar a turma, o relatório avisa sobre trabalhos sem revisor ao entrar na revisão, sobre entregas ou revisões em falta ao avançar para o cálculo ou encerramento e sobre notas por calcular ao encerrar. As transições automáticas não passam por esta página.

## Comparar e interpretar

Em **Comparar**, selecione um trabalho. Cada linha reúne notas e comentários do mesmo critério. A média simples usa as notas visíveis dos outros revisores, na escala original. A autoavaliação é apresentada em separado. O comentário global surge no fim quando existir.

Os sinais são pistas para leitura pelo docente e não alteram notas. As comparações numéricas excluem a autoavaliação, normalizam cada escala para 0–100 e usam o grupo antes da pesquisa. As contagens dos filtros indicam linhas por critério.

| Sinal | Regra |
| --- | --- |
| Divergência | Diferença de pelo menos 30 pontos percentuais no mesmo trabalho e critério |
| Nota constante | A mesma nota do mesmo revisor no mesmo critério em pelo menos três trabalhos |
| Comentário repetido | Mesmo texto do mesmo revisor em trabalhos diferentes, após uniformizar espaços e maiúsculas |
| Comentário breve | Comentário preenchido com menos de cinco palavras |
| Extremo pouco justificado | Nota até 10% ou a partir de 90% com menos de cinco palavras |
| Tendência superior ou inferior | Desvio médio de pelo menos 15 pontos percentuais face aos outros revisores em pelo menos três trabalhos comuns |

## Simular a nota do revisor

Abra **Revisões da turma → Simulador** ou selecione **Explicar nota do revisor** na coluna de uma revisão em **Comparar**. A versão 2.2 não cria tabelas nem requer dependências adicionais. O simulador requer as permissões de consulta do relatório e `mod/workshop:overridegrades`.

1. Selecione **Trabalho e revisor** e clique em **Abrir revisão**. Sem uma escolha explícita, o relatório abre a revisão com a nota automática mais baixa do primeiro trabalho disponível. Se as notas ainda não foram calculadas, abre a primeira revisão concluída.
2. Na **Situação atual**, compare os cinco níveis. **Em vigor** identifica a última configuração guardada no Workshop. Antes do primeiro cálculo aparece a opção **Predefinido** do site. A última média guardada pode diferir da previsão se houver novas avaliações, pesos ou substituições.
3. Selecione um nível na tabela para consultar a referência, as respostas originais, o peso e o desconto de cada critério. Abra **Como se obtêm estes descontos?** para ver os números da fórmula. Consulte **Como se chega à média final?** para verificar o contributo de cada trabalho avaliado pelo revisor.
4. Escolha um cenário e selecione **Simular**. A coluna **Antes** e os valores anteriores usam o mesmo nível de exigência que a previsão. Em **Efeito nos restantes revisores do trabalho**, compare o que entra na média de cada colega. **Repor** volta à situação guardada.

Cada simulação parte dos dados atuais. **Nenhum cenário grava alterações** nas notas, nos pesos, no nível de exigência, no histórico de moderação ou na pauta. Os valores introduzidos são enviados por formulário e ficam fora do endereço da página. Para efetivar uma intervenção, use a moderação em **Comparar** ou as opções de avaliação do Workshop.

| Cenário | Consequência simulada |
| --- | --- |
| Sem substituições manuais | Retira as moderações e as notas fixadas pelo docente em todo o cálculo apresentado. Mantém os pesos. |
| Substituir a nota de qualidade desta revisão | O valor inteiro indicado na escala do revisor passa a contar em todos os níveis. A nota automática continua visível. As restantes revisões conservam as suas notas manuais. |
| Alterar o peso desta revisão | Recalcula a média ponderada do trabalho, as referências e as notas automáticas dos revisores desse trabalho. Admite pesos inteiros de 0 a 16. Uma nota final fixada no Workshop continua a prevalecer. |
| Fixar a nota final do trabalho | O valor inteiro escolhido na escala do trabalho prevalece sobre a média ponderada. A qualidade das revisões mantém-se. |
| Moderar a nota dada ao trabalho | Substitui apenas a contribuição desta revisão na média do trabalho. Aceita decimais. Requer peso positivo e ausência de nota final fixada diretamente no Workshop. |

### Como interpretar a nota

A nota automática mede a concordância das pontuações. O algoritmo não lê a qualidade das justificações. Uma revisão pode coincidir com a referência e ter comentários pouco úteis. Convém consultar as respostas originais antes de intervir.

O relatório utiliza as funções do método de comparação do Moodle (`workshopeval_best`) sobre cópias em memória. Em cada trabalho, o Moodle normaliza as pontuações para 0–100 e calcula uma média ponderada por critério. As revisões mais próximas dessa avaliação média são as referências. Em caso de empate, cada revisão é comparada com a sua referência mais próxima. Uma revisão de referência recebe a nota máxima.

Para cada critério, o desvio absoluto normalizado é elevado ao cubo e dividido pelo fator do nível e pela variância ponderada, com uma variância mínima de 0,01. O resultado é multiplicado pela proporção do peso do critério e convertido para a escala de qualidade. Os fatores são 9, 7, 5, 3 e 1, do nível mais tolerante ao mais exigente. O relatório isola um desvio de cada vez para mostrar o desconto por critério. A nota automática usa a distância total arredondada pelo Moodle e tem zero como limite inferior. As parcelas apresentadas com duas casas decimais podem diferir da soma exata por arredondamento.

A **média final do revisor** é a média simples das notas de qualidade disponíveis em todos os trabalhos dessa atividade, incluindo autoavaliações. A nota manual de qualidade (`gradinggradeover`) substitui a automática (`gradinggrade`) nessa revisão. O peso afeta a comparação e a média do trabalho, sem multiplicar a nota de qualidade na média final. Com peso zero, uma revisão pode continuar a ser comparada. Se todas tiverem peso zero, não há referência nem nota automática para esse trabalho. Uma nota zero conta na média. O traço indica ausência de nota. As submissões de exemplo ficam de fora.

**Exemplo em 20 valores** — Com um desconto de 0,30 em Fundamentação e 9,00 em Clareza, a nota de qualidade é 20 − 9,30 = 10,70. Se o revisor tiver ainda uma revisão com 20, a média é 15,35. Ao atribuir manualmente 14 à primeira revisão, a média passa a (14 + 20) ÷ 2 = 17. Uma correção da nota do trabalho, por si só, preserva a média de 15,35.

### Âmbito e limites

- Funciona com Avaliação acumulativa, Avaliação acumulativa com justificações, Rubrica e Número de erros, com o método de comparação com a melhor avaliação. Requer uma escala de qualidade positiva e critérios pontuados. As estratégias exclusivamente qualitativas não permitem esta previsão.
- Apenas entram trabalhos para os quais se podem consultar o autor e o conjunto de revisões. Se parte das revisões do revisor ficar fora do grupo ou se os nomes dos revisores estiverem ocultos, a média global e a lista dos seus outros trabalhos ficam ocultas. Os filtros de pesquisa, critério e sinal não redefinem a referência.
- Uma grelha incompleta ou uma moderação desatualizada pode impedir a simulação. Confira os dados em **Comparar**. A simulação não sincroniza intervenções por iniciativa própria.
- O cálculo reflete o Workshop no momento da consulta. O docente pode repetir a simulação antes de encerrar a atividade. As alterações e bloqueios aplicados diretamente à pauta da disciplina ficam fora da previsão.

## Moderar revisões

Em **Revisões da turma → Comparar**, escolha um trabalho na fase **Cálculo das classificações**. A moderação requer a permissão `mod/workshop:overridegrades` e as permissões de consulta do relatório. O grupo selecionado tem de abranger o autor e os revisores. Nomes ocultos permanecem ocultos. A edição termina ao encerrar o Workshop. Para voltar a moderar, regresse à fase de cálculo e encerre de novo depois de conferir as notas.

1. Selecione **Moderar** junto da revisão. Compare a pontuação com o comentário original.
2. Use **Notas por critério** para escolher os níveis ou pontos permitidos pela grelha. Também pode escolher **Nota global da revisão** e indicar um valor na escala do trabalho, por exemplo 15,5 em 20. Cada decisão substitui a decisão anterior sobre essa revisão.
3. Escreva uma justificação e selecione **Pré-visualizar impacto**. Compare a contribuição da revisão e a nota final do trabalho. **Voltar a editar** conserva a proposta. Apenas **Confirmar alteração** grava a decisão. Se os dados ou a grelha mudarem entretanto, volte a abrir a revisão.
4. Abra **Histórico de moderação** para consultar as alterações, o docente, a data e os motivos. Para desfazer a intervenção numa revisão, use **Alterar → Repor a revisão original**, justifique a reposição e confirme. As intervenções nas outras revisões continuam em vigor.

### O que muda na classificação

O relatório calcula a média ponderada de todas as revisões concluídas do trabalho, incluindo autoavaliações e avaliações do professor com peso positivo. Os filtros de pesquisa, critério e sinal apenas afetam a consulta. As revisões pendentes ou com peso zero ficam fora da média. A moderação usa o peso existente. A média simples dos pares na grelha continua a descrever as respostas originais.

| Exemplo numa escala de 20 | Bruno | Carla | Diogo | Média com pesos iguais |
| --- | ---: | ---: | ---: | ---: |
| Revisões originais | 16 | 17 | 5 | 12,67 |
| Após corrigir a contribuição do Diogo | 16 | 17 | 15 | 16,00 |

A correção por critério utiliza os cálculos da própria estratégia para Avaliação acumulativa, Avaliação acumulativa com justificações, Rubrica e Número de erros. As escalas, níveis e pesos continuam a aplicar-se. Os critérios exclusivamente qualitativos ficam fora do formulário. A estratégia Comentários não tem moderação numérica. Para outras estratégias com uma nota numérica, só está disponível a correção global.

O relatório conserva os comentários, as pontuações originais, os pesos e as notas de qualidade dos revisores. Os sinais, as exportações do relatório e a grelha apresentada ao autor continuam a usar os originais. A justificação da moderação é reservada aos docentes autorizados. Para explicar a decisão ao estudante, use o comentário ao autor no Workshop.

### Recálculo, conflitos e cópias de segurança

O relatório aplica o resultado através da substituição da nota do trabalho no Workshop (`gradeover`). A nota automática continua disponível. Repor a última revisão moderada remove a substituição criada pelo relatório. A pauta recebe o resultado ao encerrar a atividade. Os bloqueios e as substituições que já existam na pauta continuam a aplicar-se.

- Uma nota fixada diretamente no Workshop tem prioridade. Para iniciar a moderação de um trabalho com nota manual, o docente tem de retirar essa substituição no Workshop. Se alguém alterar manualmente o resultado durante a moderação, as correções deixam de estar ativas após a sincronização.
- O recálculo normal do Moodle mantém a substituição. O relatório verifica as alterações às revisões quando são avaliadas de novo, na mudança de fase e no regresso do docente à atividade, incluindo após a alteração de pesos. A tarefa **Sincronizar as notas dos trabalhos com moderação** verifica as atividades abertas a cada 15 minutos, se o cron estiver ativo, para abranger também alterações externas. Mudar um peso no próprio Workshop pode afetar o cálculo da qualidade das revisões.
- Se a pontuação original de uma revisão mudar, a respetiva correção deixa de se aplicar. Alterar a grelha invalida as correções por critério baseadas na versão anterior. Verifique o histórico antes de encerrar.
- A cópia de segurança nativa da atividade não transfere o histórico do relatório. Guarde uma cópia da base de dados do site antes de migrar ou desinstalar. Uma substituição transferida pelo Workshop sem o histórico é tratada como uma nota manual. Para remover o efeito das correções antes de desinstalar o relatório, reponha as revisões originais.

## Distribuir e lembrar

**Distribuição** requer `mod/workshop:allocate` e acesso aos nomes dos dois papéis. Com grupos separados escolha um grupo. Nas fases de entrega e de revisão, selecione eventuais transferências, indique os pares a excluir, escolha se pretende evitar reciprocidade e pré-visualize a proposta.

O plano conta as atribuições já existentes, incluindo as pendentes, e sugere primeiro os revisores elegíveis com menos trabalho. Pode alterar ou ignorar cada proposta. Uma vaga sem candidato permanece por preencher. As exclusões são bidirecionais e valem apenas para as novas atribuições deste plano. O distribuidor nativo continua independente. Só a confirmação grava alterações. O plano é revalidado e apenas se transferem atribuições sem trabalho iniciado. Se a atividade entretanto mudou, gere outra proposta.

Na fase de revisão, selecione os destinatários e reveja a mensagem antes de enviar. O Moodle envia uma notificação por revisor selecionado ainda com pendências. A entrega depende da configuração de mensagens do site.

## Exportar

**Exportar** utiliza todas as páginas da seleção. Os CSV e Excel de uma folha usam os formatos ativos no Moodle e permitem organizar por critério, revisão ou estudante. O Excel de cinco folhas reúne trabalhos, revisões, critérios, estudantes e estatísticas. As estatísticas descrevem as linhas exportadas, incluindo autoavaliações quando presentes. Também pode obter um PDF de um trabalho ou um ZIP de PDF por trabalho.

A pseudonimização troca os nomes e títulos por códigos aleatórios locais a cada ficheiro ou conjunto e omite o texto livre dos comentários. Os enunciados dos critérios, níveis e notas continuam visíveis. Reveja-os antes de partilhar o ficheiro. As exportações não incluem anexos, respostas dos autores ou segundas versões.

## Aprender com a revisão

Em **As minhas revisões**, o estudante pode praticar com os exemplos disponíveis no Workshop. Depois de avaliar um exemplo, compara cada resposta com a referência do docente. A diferença é a sua nota menos a referência.

Depois do encerramento, o autor compara as avaliações recebidas com a sua autoavaliação. Pode responder a cada revisão de pares e classificar a utilidade de 1 a 4. A resposta e a apreciação ficam visíveis ao revisor correspondente e ao docente. O autor pode ainda guardar um texto revisto e uma descrição das alterações. O docente consulta estes dados em **Respostas dos autores**. Cada formulário é guardado separadamente. A aplicação avisa antes de descartar alterações noutro formulário e rejeita versões desatualizadas.

A segunda versão é textual e preserva o trabalho original e a classificação. O relatório guarda a versão atual e integra a exportação e eliminação de dados pessoais do Moodle. A cópia de segurança nativa da atividade não transfere as respostas e versões desta tabela adicional para outra disciplina. Para preservá-las, inclua a base de dados na cópia de segurança do site.

## Validação

Os testes do simulador confrontam as previsões com recálculos do Moodle na base isolada do PHPUnit. Incluem os cinco níveis, critérios sem peso, empates, várias revisões, autoavaliações, substituições de zero, pesos nulos, escalas diferentes, grupos e permissões. Os testes HTTP verificam o acesso a partir de **Comparar**, a seleção de nível sem JavaScript, o tratamento de valores inválidos, a ausência de alterações persistentes e a recusa de acesso ao estudante.

Os testes em `tests/` exercitam grupos, permissões, sinais, médias, exportações, atribuições, lembretes intercetados, respostas, concorrência e privacidade. Os testes de moderação abrangem a pré-visualização, o recálculo, as estratégias de avaliação, a reposição, a sincronização e o envio para a pauta. As análises e as exportações processam em memória as revisões da seleção. Avalie o desempenho com a dimensão real das turmas antes de instalar em produção.

## Autoria e licença · Author and licence

José Carlos Paiva · 2026. O código original está disponível sob [MIT](LICENSE) ou [GPL v3 ou posterior](COPYING.txt). A documentação original e o site usam MIT. Consulte [o âmbito de cada licença](NOTICE.md).

Original code is available under MIT or GPL v3 or later. Original documentation is MIT licensed. See [NOTICE.md](NOTICE.md) for the scope of each licence.
