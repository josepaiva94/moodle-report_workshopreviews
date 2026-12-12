# Permissões, grupos e dados

O relatório respeita as permissões do Workshop no contexto da atividade. Use contas de teste para confirmar a vista de cada perfil.

## Atribuir acesso

| Tarefa | Permissões em `mod/workshop` |
| --- | --- |
| Abrir o relatório da turma | `view`, `viewallsubmissions`, `viewallassessments` |
| Identificar participantes | `viewauthornames` e `viewreviewernames`, conforme o papel |
| Distribuir e enviar lembretes | `allocate` e acesso a ambos os nomes |
| Moderar e simular | `overridegrades` e consulta do relatório |
| Abrir a área pessoal | `submit` ou `peerassess` |

Em grupos separados, verifique também `moodle/site:accessallgroups`. A seleção do grupo inclui revisões em que autor e revisor pertencem ao grupo. Uma moderação exige acesso ao autor e a todos os revisores. A média do revisor fica oculta quando faltam dados ou o nome do revisor está protegido.

## Dados e cópias de segurança

O relatório guarda as respostas, apreciações e versões revistas em `report_workshopreviews_reply`. O histórico, as justificações das intervenções e os valores moderados ficam em `report_workshopreviews_mod`. O simulador não guarda cenários.

A cópia nativa do Workshop não transfere o histórico e as respostas destas tabelas adicionais. Conserve uma cópia completa da base de dados antes de migrar. Uma nota substituída sem o histórico correspondente passa a ser tratada como manual.

## Cron e desinstalação

A tarefa de sincronização verifica as moderações nas atividades abertas a cada 15 minutos quando o cron está ativo. Confirme a última execução em **Tarefas agendadas**. Antes de desinstalar, reponha as revisões originais se pretender retirar o efeito das correções. Verifique a pauta e os respetivos bloqueios em separado.
