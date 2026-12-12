# Instalar e atualizar

Este guia destina-se à administração do site. A versão **2.2.1** foi testada no Moodle 5.2.6 com PHP 8.3 e PostgreSQL 16.

<a class="install-link" href="/moodle-report_workshopreviews/downloads/report_workshopreviews-2.2.1.zip" download>Descarregar 2.2.1 em ZIP</a>

## Antes de começar

- Confirme que está a usar o Moodle 5.2 e que a atividade Workshop está disponível. Pode usar o relatório com as estratégias nativas. A estratégia com justificações é opcional.
- Faça uma cópia de segurança da base de dados, dos ficheiros e do código. Ensaie a atualização numa instalação de teste.
- Use o ZIP desta página. Inclui uma única pasta `workshopreviews/`, pronta a instalar.

## Instalar pelo Moodle

1. Abra **Administração do site → Módulos → Instalar módulos**.
2. Envie o ficheiro `report_workshopreviews-2.2.1.zip`. Confirme que o componente identificado é `report_workshopreviews`.
3. Leia a validação e conclua a atualização da base de dados. Mantenha o cron do Moodle ativo para executar a sincronização das moderações.

## Instalar no servidor

Extraia o ZIP de modo a obter `public/report/workshopreviews/version.php`. Execute os comandos na raiz da instalação, com o utilizador do serviço web. Escolha um único método de instalação.

```sh
php admin/cli/upgrade.php --non-interactive
php admin/cli/purge_caches.php
```

## Verificar o resultado

Num Workshop de teste com revisões concluídas, abra **Mais → Revisões da turma** como docente. Verifique a lista de revisões e abra o simulador. Entre como estudante de teste e confirme que apenas encontra a área pessoal.

## Atualizar com segurança

Confirme a versão instalada na lista de módulos. Ao substituir os ficheiros, conserve o nome da pasta e deixe o Moodle aplicar as migrações. A versão 2 introduziu as respostas dos autores. A 2.1 acrescentou o histórico de moderação e uma tarefa agendada. A 2.2 trouxe o simulador sem uma nova tabela. Para reverter uma atualização com migrações, reponha o código e a base de dados correspondentes à mesma cópia.

[Conferir permissões e dados](./access.md) · [Guia de utilização](./index.md)
