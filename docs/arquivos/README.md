# Arquivos do Kiban App — explicações simples

Cada parte do sistema tem uma explicação em português aqui.

- [ambiente.md](ambiente.md): Docker, portas, endereços e a configuração (`.env`).
- [empresas.md](empresas.md): como os dados de cada empresa ficam separados.
- [login.md](login.md): a entrada pelo Kiban Core, sem senhas na casca.
- [licenca.md](licenca.md): o que cada empresa pode usar e o funcionamento com o Core fora do ar.
- [erros-para-o-core.md](erros-para-o-core.md): os erros dos sistemas vão para a lista do Kiban Core e o Telegram do dono (`CoreErrorReporter`).
- [marca-da-empresa.md](marca-da-empresa.md): o logo e a cor da empresa no sistema, e a empresa "Sem Kiban" (white label), que não vê a Kiban em lugar nenhum.
- [modulos-e-primeiros-passos.md](modulos-e-primeiros-passos.md): como um sistema (módulo) é montado e o assistente de primeiros passos (e a lista única "Primeiros Passos da Empresa" para quem tem 2 ou mais sistemas).
- [testes.md](testes.md): os testes automáticos.
- [frota.md](frota.md): o sistema Kiban Frota (veículos e km, abastecimento, manutenção e agenda, vistorias, avisos, ficha em PDF, planilhas e limpeza de fotos).
- [ponto.md](ponto.md): o sistema Kiban Ponto (regras por país, locais de trabalho com ponto no mapa, funcionários com ou sem login).
- [campo.md](campo.md): o sistema Kiban Campo (ordens de serviço), primeira versão completa: clientes, tipos de serviço e modelos por ramo, OS e agenda com mapa, orçamentos aprovados pelo link, o técnico no celular sem internet e o relatório com a cara da empresa.
- [agenda.md](agenda.md): o sistema Kiban Core Agenda (agendamento online, primeiro ramo pet shop): clientes e pets, serviços por porte, profissionais com horários do Ponto, agenda da recepção, link de agendamento público, "pet pronto" e lembretes pelo WhatsApp, pacotes, faltas, comissões e o leva e traz pelo Campo.
- [pessoas.md](pessoas.md): um sistema com vários módulos; quem acessa o quê (perfis de acesso); cadastrar pessoas, enviar o acesso pelo WhatsApp, entrar pelo celular e o app na tela do celular.
- [avisos.md](avisos.md): os avisos dentro do sistema (o sino e o quadro "Atenção"), sem e-mail.
- [registros-de-acesso.md](registros-de-acesso.md): Marco Civil, o que fica guardado de cada acesso (IP, porta, aparelho), por quanto tempo e como exportar numa ordem judicial.
- [conexoes.md](conexoes.md): as conexões entre os sistemas (o que um faz pelo outro), a janela "seus sistemas agora trabalham juntos" e a página Empresa → Integrações (com o contador de novidades no menu; a janela só aparece para sistema contratado depois, até 3 conexões, com vídeo curto opcional).
- [documentos.md](documentos.md): documentos e vencimentos das pessoas (CNH, ASO, treinamentos NR), com anexo, aviso no sino antes de vencer, a tela Vencimentos e a ligação com a Frota e o Campo.
- [cursos.md](cursos.md): cursos e treinamentos (parte dos documentos): quem precisa de cada curso, "falta fazer", a tabela pessoas × cursos, próximas renovações, lançar turma e o comprovante de cursos em PDF.
- [epi.md](epi.md): EPI e ferramentas das pessoas (catálogo com CA, vida útil e estoque, entrega assinada com o dedo no celular, devolução e troca, ficha da NR-6 em PDF, avisos no sino e a ligação com o Campo).
- [rotina.md](rotina.md): o módulo Kiban Core Rotina (tarefas do dia e horas por projeto).
- [pmoc.md](pmoc.md): o Kiban Core PMOC (planos de manutenção preventiva, visitas que viram OS e o documento em PDF).
- [estoque.md](estoque.md): o Kiban Core Estoque (materiais, estoque do técnico ligado ao Campo e comodato por número de série).
- [despesas.md](despesas.md): o Kiban Core Despesas (reembolso de gastos com foto do recibo, aprovação, pagamento por pessoa e a ligação com a Frota).
- [pedidos.md](pedidos.md): o Kiban Core Pedidos (nome provisório; pronto, ainda não vendido): pedidos por telefone e WhatsApp para quem vende comida, quadro da cozinha com comanda, entregas na ordem sugerida com o Google Maps, ritmo de cada cliente (verde, amarelo, vermelho), mapa de clientes e clientes sumidos com a mensagem pelo WhatsApp.
- [caixa.md](caixa.md): o Kiban Core Caixa (pronto, ainda não vendido): a receber com entrada e parcelas, "Recebi" num toque, Pix copia e cola da própria chave, cobrança educada pelo WhatsApp, gastos com foto do recibo e o mês em números (com planilha); com o Campo, o orçamento aprovado vira cobrança sozinho.
- [dinheiro-e-idioma.md](dinheiro-e-idioma.md): valores em dinheiro iguais em todos os idiomas ("R$ 31,20") e o idioma das páginas sem login (segue o celular do cliente).
- [valor-e-diferenciais.md](valor-e-diferenciais.md): os diferenciais de 09/11/2026: "Por que deu isso?" no espelho, Resumo da Semana, importar planilhas (colaboradores e veículos), Baixar todos os dados, Página do cliente final e o que ficou pronto mas desligado (Pergunte ao seu Sistema, WhatsApp automático).
