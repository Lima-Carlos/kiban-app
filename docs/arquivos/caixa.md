# Kiban Core Caixa (o dinheiro da pequena empresa, pelo celular)

Primeira versão (05/12/2026), **pronta mas ainda não vendida**: sem preço, fora do catálogo do Core (`kiban:catalog-launch`) e sem vídeos. Código do produto no Core: `caixa` (en: Cash, es: Caja). O nome aparece só nos arquivos de tradução (`lang/*/caixa.php`, chave `module`).

Para quem: a empresa pequena que faz tudo pelo celular. O exemplo que originou o pedido: um eletricista (dono + 1 funcionário) que faz o orçamento na casa do cliente, combina entrada + parcelas e precisa lembrar de cobrar.

**Não confundir com o módulo "Despesas"**: as Despesas são o reembolso do que os funcionários gastam. Os "Gastos" do Caixa são o que a empresa paga (material, funcionário, combustível...).

## O que tem
- **Caixa (a tela inicial do módulo)**, feita para o celular:
  - dois botões grandes no topo: **"Novo recebimento"** e **"Lançar gasto"** (um toque);
  - o mês em números: entrou (recebido), saiu (gastos), resultado e quanto falta receber;
  - as parcelas para cobrar, em cartões: **Vencidas** (a mais atrasada primeiro, com os dias de atraso), **Vencem hoje** e **Próximos 3 dias**.
  - Cada parcela tem: **"Recebi"** (um toque: hoje, valor cheio e a forma combinada; aparece "Desfazer" na mensagem), **"Cobrar pelo WhatsApp"**, **"Pix"** (QR Code e código copia e cola) e **"Outro valor ou dia"** (para desconto, juros ou pagamento em outro dia).
- **A receber** (cobranças): cliente (o mesmo cadastro de clientes do Campo, da Agenda e dos Pedidos; com o "+" para cadastrar só com nome e celular), o que é, valor total, forma de pagamento (Pix, dinheiro, cartão, transferência, boleto), **entrada** (em R$ ou %) e **parcelas** (1× a 24×, todo mês, a cada 15 dias ou toda semana, com o dia da primeira). As parcelas aparecem enquanto se digita. Opcional: ligar a uma OS do Campo.
  - Valores sempre em centavos; as parcelas **sempre somam o total** (a última leva o arredondamento).
  - "Vencida" não é guardada: é a parcela em aberto depois do dia do vencimento, **no fuso da empresa** (meia-noite em São Paulo, não em Londres).
  - A ficha da cobrança mostra total, recebido, falta receber e cada parcela em cartão com os mesmos botões.
  - Cobrança nunca é apagada: **"Cancelar cobrança"** (com o motivo) para as parcelas em aberto; as pagas continuam no caixa.
- **Pix da própria empresa** (Configurações do Caixa): tipo da chave (CPF, CNPJ, celular, e-mail ou aleatória), a chave, o nome e a cidade que aparecem no app do banco. O sistema monta o **Pix copia e cola** (BR Code do Banco Central, com o valor e uma referência como "CX12P1") e o **QR Code**. O dinheiro cai direto na conta da empresa: a Kiban não passa por ele, não há taxa nem conta em serviço de pagamento.
- **Cobrar pelo WhatsApp**: abre o WhatsApp do cliente com uma mensagem educada em nome da empresa (valor, qual parcela, vencimento e o Pix copia e cola). **Nada é enviado sozinho.** A mensagem pode ser mudada nas configurações ({nome}, {empresa}, {valor}, {parcela}, {vencimento}, {pix}). Fica anotado "lembrete enviado em...".
- **Gastos**: tipo (Material, Funcionário, Compras/produtos, Combustível/transporte, Ferramentas, Outros), valor, dia, descrição, pago com, **foto do recibo** tirada na hora (disco privado da empresa) e, se quiser, o cliente ou a OS do gasto. O botão "Lançar gasto" abre a janela direto.
- **Relatório do Caixa** (mês a mês, com anterior/próximo): entrou, saiu, resultado, a receber e vencido; por cliente (recebido no mês e o que falta); gastos por tipo; lista de vencidas; e **"Baixar planilha"** (Excel com Resumo, Recebido, Gastos e A receber; valores como número).
- **Início**: quadro "Caixa: para cobrar" (vencidas, hoje e próximos dias, com quantidade e valor) e os dois botões. No quadro **"Atenção"**: parcelas vencidas, que vencem hoje e nos próximos 3 dias. Sem e-mail (só o "Atenção", decisão do dono).
- **Resumo da Semana** do dono: recebido, gastos e vencidos da semana.

## Com o Campo (Integrações)
- O orçamento **aprovado pelo cliente no link** vira cobrança no Caixa **sozinho**, com a entrada e as parcelas combinadas no orçamento (a entrada vence no dia da aprovação). Uma cobrança por orçamento, ligada à OS que nasceu dele.
- O link do orçamento, o relatório da OS e a página do cliente mostram as parcelas (pagas e em aberto) e o Pix da próxima.
- Sem o Caixa, o Campo funciona como sempre. Está no catálogo de conexões (`caixa_field`, Empresa → Integrações). Como o Caixa ainda não é vendido, ele não aparece em "Com o Caixa, você também teria..." (`Module::forSale()`).

## Primeiros passos
1. Informe a sua chave Pix (configurações). 2. Lance o primeiro recebimento. 3. Lance um gasto. Nenhum passo trava o outro.

## Quem usa (funções)
- **Gestor do caixa**: tudo, inclusive relatório e configurações (dono e administradores sempre são gestores).
- **Lança recebimentos e gastos** (ex.: o funcionário): nova cobrança, "Recebi", WhatsApp, Pix e gastos. Não vê o relatório nem as configurações (o resultado da empresa fica com o dono).
- **Somente consulta**: olha tudo, inclusive o relatório, sem mudar nada.

## Decisões
- **Pix estático (copia e cola) da própria chave**: grátis e sem conta em serviço de pagamento. O sistema não sabe sozinho quando o cliente pagou: quem recebe toca em "Recebi". Pix automático (com confirmação) precisaria de um banco/serviço pago; fica para depois.
- **Pagamento diferente do combinado**: "Outro valor ou dia" guarda o valor que realmente entrou (desconto ou juros), e a parcela conta como paga. Não há pagamento parcial de uma parcela nesta versão.
- **Cobrança com pagamento não muda**: para corrigir, cancelar e fazer outra (o histórico fica certo).
- **Categorias fixas** (lista curta, fácil de tocar no celular); lista editável fica para depois, se pedirem.
- **Assinatura com o dedo** é parte do Campo (orçamento e OS), não do Caixa.

## Arquivos
- `app/Modules/Caixa/CaixaModule.php`: o módulo (passos, telas, funções, "Atenção", resumo da semana e a escuta do orçamento aprovado no `boot()`).
- `app/Modules/Caixa/Models/`: `CaixaSetting` (chave Pix, mensagem, numeração), `Receivable` (cobrança), `Installment` (parcela; situação calculada), `Expense` (gasto).
- `app/Modules/Caixa/Enums/`: `CaixaRole`, `ExpenseCategory`, `InstallmentStatus`.
- `app/Modules/Caixa/Services/ReceivableService.php`: toda regra das cobranças (criar, parcelas, "Recebi", desfazer, cancelar, a partir do orçamento).
- `app/Modules/Caixa/Services/ExpenseBook.php`: regras dos gastos (e apagar o recibo junto).
- `app/Modules/Caixa/Services/CaixaReports.php`: os números (mês, vencidas, hoje, próximos dias, por cliente, por tipo, "Atenção", semana e a planilha).
- `app/Modules/Caixa/Services/CaixaMessages.php`: Pix de uma parcela e a mensagem do WhatsApp.
- `app/Modules/Caixa/Services/CaixaAccess.php` e `CaixaException.php`; `Policies/` (`CaixaPolicy`, `ReceivablePolicy`: cobrança nunca é apagada).
- `app/Modules/Caixa/Filament/`: `CaixaHomePage` (a tela do caixa), `Receivables/` (a receber: lista, nova, ficha), `Expenses/` (gastos), `CaixaReportsPage`, `CaixaSettingsPage`, `CaixaWidget` (Início), `CaixaFields` e `Concerns/HandlesInstallments` (os botões de cada parcela).
- `resources/views/caixa/`: `home`, `receivable`, `installment-row` (o cartão da parcela), `pix-modal`, `report`, `widget`.
- `app/Support/PixPayload.php`: o Pix copia e cola (BR Code com CRC16), compartilhado.
- `app/Support/Payments/Installments.php` e `PaymentMethod.php`: parcelas em centavos e formas de pagamento, compartilhadas com o Campo; textos em `lang/*/payments.php`.
- `app/Connections/Bridges/FieldCaixa.php`: a ponte Campo + Caixa.
- `database/migrations/2026_12_05_100000_create_caixa_tables.php`: `cx_settings`, `cx_receivables`, `cx_installments`, `cx_expenses`.
- `lang/*/caixa.php`: os textos nos 3 idiomas.
- Testes: `tests/Feature/CaixaTest.php`, `CaixaFieldTest.php` e `PixPayloadTest.php`.

## Próximas partes (não estão nesta versão)
- Pix com confirmação automática (precisa de banco/serviço pago: decisão do dono).
- Recibo em PDF para o cliente e cobrança de juros/multa automáticos.
- Lista de tipos de gasto editável; contas fixas do mês (aluguel, internet).
