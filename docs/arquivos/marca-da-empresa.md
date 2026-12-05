# Com a marca da empresa ("white label")

Desde 05/12/2026, o sistema usa a identidade que a empresa preenche em **Empresa → Identidade**:

- **o logo** aparece no topo do menu e na aba do navegador, no lugar do logo da Kiban;
- **a cor** vira a cor dos botões e dos destaques, no lugar do azul da Kiban.

Sem identidade preenchida, tudo continua como antes: o logo e o azul da Kiban.

## Empresa "Sem Kiban"

Na central (Clientes → a empresa), o interruptor **"Sem Kiban (marca da própria empresa)"** vai na licença (`tenant.white_label`). Com ele ligado:

- todo texto que diz "Kiban" mostra o nome da empresa, e "Minha conta Kiban" vira "Minha conta". Quem faz isso é o `BrandedTranslator`, que vale para todas as telas;
- o nome no topo e no título da aba é o da empresa. Sem logo, aparece o nome, nunca o logo da Kiban;
- somem do menu do usuário a "Minha conta Kiban" e a "Privacidade" da Kiban;
- somem as faixas de teste grátis e de fatura da Kiban, porque a equipe cobra essa empresa direto.

Feito para o cliente eletricista (`kiban-core/docs/planejamento/cliente-eletricista.md`), mas vale para qualquer empresa.

**Ainda falta**, e fica para quando houver o domínio neutro:

- o login, que hoje passa pela central da Kiban;
- o ícone do aplicativo instalado.

**Para o advogado:** a empresa "Sem Kiban" fica sem o atalho da Privacidade da Kiban. O canal de privacidade das pessoas dela passa a ser a própria empresa.

## Arquivos

- `app/Support/CompanyBrand.php`: o nome, o logo, a cor e o ícone da aba da empresa atual, além de saber se ela é "Sem Kiban".
- `app/Support/BrandedTranslator.php`: troca "Kiban" pelo nome da empresa nos textos, só nas empresas "Sem Kiban".
- `app/Providers/Filament/AppPanelProvider.php`: usa o `CompanyBrand` no logo, no nome, na cor, no ícone, no menu do usuário e nas faixas.
- `lang/*/app.php`, grupo `white_label`: as palavras que entram no lugar de "conta Kiban".
- Teste: `tests/Feature/CompanyBrandTest.php`.

**Tons da cor (05/12/2026):** a cor da empresa vira a cor dos botões **do jeito que foi escolhida**. O `CompanyBrand::anchored()` ajusta os tons claros e escuros em volta dela. Sem esse ajuste, um cinza-escuro saía cinza-claro, porque o gerador de tons do Filament põe toda cor num tom médio. As páginas públicas da empresa também deixam de mostrar o ícone da Kiban na aba: aparece o logo da empresa ou uma bolinha na cor dela.

## Endereço neutro (05/12/2026)

`App\Support\Vanity` deixa o sistema responder num **endereço neutro** da empresa, como `braz.31-220-73-231.sslip.io`, antes de ela ter domínio próprio. Nesse endereço:

- os links ficam nele (`Tenant::url()`);
- o login vai para o endereço neutro da central e volta para o mesmo endereço (`SingleSignOnController`).

Configuração: `KIBAN_VANITY_HOSTS="host-do-app=https://host-da-central"`. O lado da central está em `kiban-core/docs/arquivos/marcas.md`. Teste: `tests/Feature/VanityHostTest.php`.
