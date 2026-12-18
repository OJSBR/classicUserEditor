# Classic User Editor — OJS and OMP plugin

[![OJS](https://img.shields.io/badge/OJS-3.5-brightgreen)](https://pkp.sfu.ca/ojs/)
[![OMP](https://img.shields.io/badge/OMP-3.5-brightgreen)](https://pkp.sfu.ca/omp/)
[![Version](https://img.shields.io/badge/version-5.1.0.0-blue)](version.xml)
[![License](https://img.shields.io/badge/license-GPL--3.0-lightgrey)](LICENSE)

**⬇️ Install package:** [OJS / OMP 3.5](https://github.com/OJSBR/classicUserEditor/releases/download/5.1.0.0/classicUserEditor-5.1.0.0.tar.gz) — or browse all [Releases](../../releases).

A generic plugin for **Open Journal Systems (OJS)** and **Open Monograph Press (OMP)** that
gives managers and administrators **direct editing of users** again — given name, family name,
email and roles — as in earlier versions, **without patching the core**. The 3.5 invitation
manager keeps working alongside it.

> **The user management shown by this plugin is PKP's own:** the classic user grid and user forms
> that the [Public Knowledge Project](https://pkp.sfu.ca) built for OJS and OMP up to 3.4, still
> shipped in pkp-lib 3.5. The plugin, **developed and maintained by [OJSBR](https://ojsbr.com)**,
> only brings that screen back. See [Credits & authorship](#credits--authorship).
>
> **Before enabling it, read [Data protection: where this plugin fits](#data-protection-where-this-plugin-fits).**

## Compatibility & branches

| Application | Branch | Plugin release |
|-------------|--------|----------------|
| OJS 3.5.x and OMP 3.5.x | [`stable-3_5_0`](../../tree/stable-3_5_0) *(default)* | 5.1.0.0 |

> Since 1.0.2.0 the same package serves OJS and OMP. The former `classicUserEditorOmp`
> repository is archived; its releases stay available there.

## The problem

In OJS 3.5 the *Users* tab of **Settings → Users & Roles** became the Vue components
`<user-access-manager>` and `<user-invitation-manager>`: maintaining an existing account now
depends on **invitations** (the person has to accept), and direct editing of name, email and
roles is no longer offered in the interface.

The classic user grid (`grid.settings.user.UserGridHandler`) **still ships with pkp-lib 3.5** —
it is simply not displayed any more. This plugin brings it back.

## What it does

Adds an **"Edit users (classic)"** tab to Settings → Users & Roles with the full classic grid:

- **Edit user** — given name, family name, public name, email, password, country, affiliation,
  biography, languages, **roles** and which roles appear on the Editorial Team page;
- Send email, Disable, Remove, Log in as, Merge user, Add user.

The **3.5 invitation manager is untouched** in the *Users* tab — both paths work in parallel:
invite when you want the person to confirm, edit directly when the team has to fix a record.

### "Appear on Masthead" only for the Editorial Team roles

The *Appear on Masthead* block that 3.5 added to the classic form lists **every** role of the
journal, including roles that never appear on the Editorial Team page, such as Author or Reader.

The plugin keeps in that list only the roles that can actually appear there: those flagged for the
masthead under **Roles**, reviewers excluded (core lists reviewers by their completed reviews, not by
role). This is done on the server, through the form's own `userdetailsform::display` and
`userroleform::display` hooks — no script and no template change.

The roles left out of the list keep, on save, exactly what their untouched checkbox would have
submitted: the value the assignment already has, or core's default for a role assigned now (through
the `::validate` hooks of the same forms). So hiding them never changes stored data.

### Roles column on databases upgraded from OJS 3.3

Core fills the *Roles* column of this grid through
`UserUserGroup::scopeWithActiveAndActiveInFuture()`, which opens with
`whereNotNull('date_start')`. The migration that created that column
(`I9462_UserUserGroupsStartEndDate`) only adds it and never fills it in for the assignments that
already existed, so on a database upgraded from OJS 3.3 practically every row has an empty
`date_start` and the column comes out **empty for every user**.

The plugin therefore serves the grid through its own `ClassicUserGridHandler`, which replaces that
single column with a query that reads an empty `date_start` as active — the same reading core's own
`scopeWithActive()` applies to sign-in, permissions and the Editorial Team page. Nothing else in the
grid changes, and no core file is touched.

On a fresh OJS 3.5 install the question does not arise: assignments created by 3.5 already carry a
start date.

## Installation

1. Download the release (or clone the branch).
2. Install via **Settings → Website → Plugins → Upload A New Plugin**, or extract the folder
   into `plugins/generic/` so you get `plugins/generic/classicUserEditor/`.
3. Enable **Classic User Editor** under the *Generic* plugins list. The tab shows up in
   **Settings → Users & Roles**.

There is nothing to configure.

## Permissions

The tab only exists on the Users & Roles page, which is reachable by journal managers and
administrators. Every action is still authorised by core itself
(`Validation::getAdministrationLevel()`), which prevents, for example, a manager of one journal
from editing an account they have no authority over.

## Data protection: where this plugin fits

**Why OJS 3.5 moved to invitations.** In 3.5, PKP changed user maintenance so that the person
confirms what is done to their own account: an invitation to take a role, a change that the person
accepts. That design follows data protection laws such as the European Union's **GDPR**, which ask
that people stay informed about, and in control of, the personal data and roles attached to them.

**What this plugin changes.** It lets journal managers and administrators edit a user's name, email
and roles **directly, without the person's confirmation**, as in OJS 3.4 and earlier. The person is
not asked and, unless the team writes to them, is not told.

**Where it can be used.**

- **Where the GDPR does not apply** and local law does not require the person's confirmation, the
  plugin saves the extra work the invitations bring to system administrators. PKP itself pointed
  this out in the [community forum](https://forum.pkp.sfu.ca/t/ojs-3-5-journal-manager-access-to-user-invitation-over-ride-feature/98912).
- **Where the GDPR applies** (EU and EEA journals, or journals that process data of people in the
  EU), and **under similar laws** (Brazil's LGPD, the UK GDPR and others), the journal is the data
  controller and must have a lawful basis for each change. Correcting an obvious error at the
  person's own request is usually fine; changing someone's email or giving them a role without
  telling them may not be. Check with your institution's data protection officer before enabling
  the plugin, and keep using the invitations when the person should confirm the change.

In every case, the responsibility for each change rests with the journal that makes it. This plugin
does not give legal advice and does not decide for you whether direct editing is allowed.

## How it works (technical)

- The tab is added through the `Template::Settings::access` hook — the same mechanism the
  `staticPages` plugin uses for Website settings — and loads the grid with
  `{load_url_in_div … inVueEl=true}`.
- The grid is served by the plugin's own `ClassicUserGridHandler`, registered through the
  `LoadComponentHandler` hook and subclassing core's `UserGridHandler`. Since
  `GridHandler::addColumn()` indexes the columns by id, only the *Roles* column is replaced.
- The *Appear on Masthead* list is filtered in the `userdetailsform::display` and
  `userroleform::display` hooks, with the same query the public page uses
  (`UserGroup::masthead(true)->excludeRoles([REVIEWER])`); the roles left out keep their value
  through the `::validate` hooks of the same forms.
- No core file or template is patched, no script is added to the page and nothing is stored by the
  plugin.

## Tests

- **PHPUnit** (`tests/*Test.php`, on `PKP\tests\PKPTestCase`): the class against the installed
  PKP, the plugin found by PKP's plugin registry, the grid being the core one with the plugin's
  Roles column, only the plugin's component answered by the `LoadComponentHandler` hook, the
  roles offered for the Editorial Team page (reviewers left out), the *Appear on Masthead* list
  restricted to them, the value kept for the roles left out, no script shipped, the tab markup, and
  the 38 translations. From the OJS root:

  ```bash
  lib/pkp/lib/vendor/bin/phpunit --configuration lib/pkp/tests/phpunit.xml --no-coverage "$PWD/plugins/generic/classicUserEditor/tests"
  ```

- **Cypress** (`cypress/tests/functional/ClassicUserEditor.cy.js`, run by
  [pkp-github-actions](https://github.com/pkp/pkp-github-actions) on every push): enables the
  plugin and lists the users of the journal in the plugin's tab. Given an ordinary account of
  the journal (`editableUserId`, `editableUserName`), it also checks that the Roles column shows
  an assignment with no start date — the state of every assignment in a database upgraded from
  OJS 3.3 — and that the classic form opens untouched by any script, with *Appear on Masthead*
  shorter than the list of roles and no reviewer in it. Nothing is saved: the form is opened and
  closed.
- Verified by hand on OJS 3.5.0.7: the list shows only the Editorial Team roles, and saving keeps
  the stored value of the roles left out.

Tests are kept in the repository and are not part of the release package.

## Credits & authorship

- **The classic user management** (the user grid `grid.settings.user.UserGridHandler`, the user
  and roles forms `UserDetailsForm` and `UserRoleForm`, and their templates) **is the work of the
  [Public Knowledge Project](https://pkp.sfu.ca) and the OJS/OMP contributors**. It was the user
  screen of OJS and OMP up to 3.4 and is still shipped in pkp-lib 3.5. This plugin only displays it
  again and adjusts two details around it (the *Roles* column and the *Appear on Masthead* list).
- **Plugin developed and maintained by** [OJSBR](https://ojsbr.com).
- Thanks to the PKP team for encouraging its submission to the Plugin Gallery
  ([issue #1](../../issues/1), [forum](https://forum.pkp.sfu.ca/t/ojs-3-5-journal-manager-access-to-user-invitation-over-ride-feature/98912)).

## AI use

Generative AI was used for testing and review. Every change is reviewed and tested by OJSBR, which
is responsible for the published releases.

## Contributing

Issues and pull requests are welcome. Please target the branch matching the OJS version you
are working against. See [`CONTRIBUTING.md`](CONTRIBUTING.md).

## License

Distributed under the **GNU GPL v3**, the same license as OJS, OMP and pkp-lib, whose classic user
management this plugin displays. See [`LICENSE`](LICENSE) and `docs/COPYING`.

---

## 🇧🇷 Português

Plugin genérico para o **Open Journal Systems (OJS)** e o **Open Monograph Press (OMP)** que
devolve ao gerente e ao administrador a **edição direta de usuários** — nome, sobrenome, e-mail e
papéis — como nas versões anteriores, **sem alterar o núcleo**. O gerenciador de convites do 3.5
continua funcionando em paralelo.

> **A gestão de usuários que este plugin mostra é da própria PKP:** a grade e os formulários
> clássicos de usuário que o [Public Knowledge Project](https://pkp.sfu.ca) criou para o OJS e o
> OMP até a versão 3.4, e que continuam no pkp-lib 3.5. O plugin, **desenvolvido e mantido pela
> [OJSBR](https://ojsbr.com)**, apenas traz essa tela de volta. Veja [Créditos e autoria](#créditos-e-autoria).
>
> **Antes de ativar, leia [Proteção de dados: onde este plugin cabe](#proteção-de-dados-onde-este-plugin-cabe).**

### Compatibilidade e branches

| Aplicação | Branch | Release do plugin |
|-----------|--------|-------------------|
| OJS 3.5.x e OMP 3.5.x | `stable-3_5_0` *(padrão)* | 5.1.0.0 |

> A partir da 1.0.2.0 o mesmo pacote serve OJS e OMP. O repositório `classicUserEditorOmp`
> está arquivado; as releases dele continuam disponíveis lá.

### O problema

No OJS 3.5 a aba *Usuários* de **Configurações → Usuários e Papéis** passou a ser o componente
Vue `<user-access-manager>` junto do `<user-invitation-manager>`: a manutenção de contas
existentes passou a depender de **convites** (a pessoa precisa aceitar), e a edição direta de
nome, e-mail e papéis deixou de ser oferecida na interface.

A grade clássica de usuários (`grid.settings.user.UserGridHandler`) **continua no pkp-lib 3.5** —
apenas deixou de ser exibida. Este plugin volta a exibi-la.

### O que faz

Acrescenta uma aba **"Editar usuários (clássico)"** em Configurações → Usuários e Papéis, com a
grade clássica completa:

- **Editar usuário** — nome próprio, sobrenome, nome público, e-mail, senha, país, afiliação,
  biografia, idiomas, **papéis** e quais papéis aparecem na Equipe Editorial;
- Enviar e-mail, Desabilitar, Remover, Acessar Como, Mesclar usuário, Incluir usuário.

O **gerenciador de convites do 3.5 continua intacto** na aba *Usuários* — os dois caminhos
funcionam em paralelo: convite quando você quer a confirmação da pessoa, edição direta quando a
equipe precisa corrigir um cadastro.

#### "Aparecer no expediente" só nos papéis da Equipe Editorial

O bloco *Aparecer no expediente* que o 3.5 acrescentou ao formulário clássico lista **todos** os
papéis da revista, inclusive papéis que nunca aparecem na página Equipe Editorial, como Autor ou
Leitor.

O plugin deixa nessa lista só os papéis que podem mesmo aparecer lá: os marcados como expediente em
**Papéis**, sem os de avaliador (o núcleo lista avaliadores pelos pareceres concluídos, não pelo
papel). Isso é feito no servidor, pelos ganchos do próprio formulário (`userdetailsform::display` e
`userroleform::display`), sem script e sem trocar template.

Os papéis que saem da lista guardam, ao salvar, exatamente o que a caixa intocada enviaria: o valor
que a designação já tem, ou o padrão do núcleo para um papel concedido agora (pelos ganchos
`::validate` dos mesmos formulários). Esconder não muda dado gravado.

### Coluna Papéis em bases migradas do OJS 3.3

O núcleo preenche a coluna *Papéis* desta grade com
`UserUserGroup::scopeWithActiveAndActiveInFuture()`, que começa por
`whereNotNull('date_start')`. A migração que criou essa coluna
(`I9462_UserUserGroupsStartEndDate`) apenas a acrescenta e nunca a preenche para as designações que
já existiam — então, numa base migrada do OJS 3.3, praticamente toda linha fica com `date_start`
vazio e a coluna sai **vazia para todos os usuários**.

Por isso o plugin serve a grade pelo seu próprio `ClassicUserGridHandler`, que troca só essa coluna
por uma consulta que lê `date_start` vazio como ativo — a mesma leitura que o `scopeWithActive()` do
núcleo aplica ao login, às permissões e à página Equipe Editorial. O resto da grade não muda, e
nenhum arquivo do núcleo é alterado.

Em instalação nova do OJS 3.5 o problema não existe: as designações criadas pelo 3.5 já nascem com
data de início.

### Instalação

Instale em **Configurações → Website → Plugins → Enviar um novo plugin**, ou extraia a pasta em
`plugins/generic/` (ficando `plugins/generic/classicUserEditor/`). Depois ative a **Edição
Clássica de Usuários** na lista de plugins *Genéricos*. A aba aparece em **Configurações →
Usuários e Papéis**. Não há nada para configurar.

### Permissões

A aba só existe na página Usuários e Papéis, acessível a gerentes da revista e administradores.
Cada ação continua validada pelo próprio núcleo (`Validation::getAdministrationLevel()`).

### Proteção de dados: onde este plugin cabe

**Por que o OJS 3.5 passou a usar convites.** No 3.5, a PKP mudou a manutenção de usuários para que a
própria pessoa confirme o que é feito na conta dela: o convite para assumir um papel, a mudança que
ela aceita. Esse desenho segue leis de proteção de dados como o **GDPR** da União Europeia, que pedem
que a pessoa saiba e tenha controle sobre os dados pessoais e os papéis ligados a ela.

**O que este plugin muda.** Ele permite que gerentes e administradores editem nome, e-mail e papéis
de um usuário **diretamente, sem a confirmação da pessoa**, como no OJS 3.4 e anteriores. A pessoa
não é consultada e, se a equipe não escrever a ela, também não é avisada.

**Onde pode ser usado.**

- **Onde o GDPR não se aplica** e a lei local não exige a confirmação da pessoa, o plugin poupa o
  trabalho extra que os convites trazem aos administradores do sistema. A própria PKP apontou isso no
  [fórum da comunidade](https://forum.pkp.sfu.ca/t/ojs-3-5-journal-manager-access-to-user-invitation-over-ride-feature/98912).
- **Onde o GDPR se aplica** (revistas da União Europeia e do Espaço Econômico Europeu, ou que tratam
  dados de pessoas na UE), e **sob leis parecidas** (a LGPD no Brasil, o UK GDPR e outras), a
  revista é a controladora dos dados e precisa de base legal para cada mudança. Corrigir um erro
  evidente a pedido da própria pessoa costuma ser tranquilo; trocar o e-mail de alguém ou dar um papel
  sem avisar pode não ser. Consulte o encarregado de dados (DPO) da instituição antes de ativar o
  plugin e continue usando os convites quando a pessoa deve confirmar a mudança.

Em todos os casos, a responsabilidade por cada mudança é da revista que a faz. Este plugin não dá
orientação jurídica e não decide por você se a edição direta é permitida.

### Idiomas

Nome, descrição e textos do plugin nos **38 idiomas** do conjunto padrão da PKP (revisados em
inglês, português, espanhol, catalão, galego, francês, italiano, alemão e holandês; os demais ficam
marcados para revisão).

### Testes

PHPUnit em `tests/` (sobre `PKP\tests\PKPTestCase`) e Cypress em `cypress/tests/functional/`
(rodado pelo [pkp-github-actions](https://github.com/pkp/pkp-github-actions) a cada push), com o
comando da seção em inglês. A suíte cobre a classe contra o PKP instalado, o plugin encontrado pelo
registro de plugins, a grade sendo a do núcleo com a coluna Papéis do plugin, só o componente do
plugin respondido no hook `LoadComponentHandler`, os papéis oferecidos para a página Equipe
Editorial (sem os de avaliador), a lista *Aparecer no expediente* restrita a eles, o valor mantido
nos papéis que saem da lista, nenhum script no pacote, a marcação da aba e as 38 traduções. O Cypress
liga o plugin e lista os usuários na aba do plugin; com uma conta comum da revista
(`editableUserId`, `editableUserName`), confere ainda que a coluna Papéis mostra designação sem data
de início — como ficam todas numa base migrada do OJS 3.3 — e que o formulário clássico abre sem nenhum
script do plugin, com *Aparecer no expediente* menor que a lista de papéis e sem avaliador; nada é
salvo. Conferido à mão no OJS 3.5.0.7: a lista mostra só os papéis da Equipe Editorial, e salvar
mantém o valor gravado dos papéis que saem da lista.

Os testes ficam no repositório e não fazem parte do pacote da release.

### Créditos e autoria

- **A gestão clássica de usuários** (a grade de usuários `grid.settings.user.UserGridHandler`, os
  formulários de usuário e de papéis `UserDetailsForm` e `UserRoleForm`, e seus templates) **é
  trabalho do [Public Knowledge Project](https://pkp.sfu.ca) e dos colaboradores do OJS/OMP**. Foi a
  tela de usuários do OJS e do OMP até a versão 3.4 e continua no pkp-lib 3.5. Este plugin apenas a
  exibe de novo e ajusta dois detalhes em volta dela (a coluna *Papéis* e a lista *Aparecer no
  expediente*).
- **Plugin desenvolvido e mantido pela** [OJSBR](https://ojsbr.com).
- Agradecemos à equipe da PKP pelo incentivo para submetê-lo à galeria de plugins
  ([issue #1](../../issues/1), [fórum](https://forum.pkp.sfu.ca/t/ojs-3-5-journal-manager-access-to-user-invitation-over-ride-feature/98912)).

### Uso de IA

IA generativa para testes e revisão. Toda mudança é revisada e testada pela OJSBR, que responde
pelas releases publicadas.

### Licença

Distribuído sob a **GNU GPL v3**, a mesma licença do OJS, do OMP e do pkp-lib, cuja gestão clássica de
usuários este plugin exibe. Veja [`LICENSE`](LICENSE) e `docs/COPYING`.
