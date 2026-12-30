# Changelog — juno

App-specifieke changelog. Server-niveau werk staat in `/home/claude/CHANGELOG.md`.

---

## 2026-12-30 (III) — Het rolprompt is een gewoon document

- `role_*.md` krijgt geen aparte behandeling meer: op de teampagina is het een vinkje zoals elk document (aan- en uitvinken, en
  of het als bestand klaarstaat regel je op het document zelf). De uitleg "gaat in de prompt, niet in de context" is weg.
- `GET /ticks/{tick}/agent`: het veld `role_prompt` is vervallen; het rolprompt staat in `documents` zodra het aan de agent
  gekoppeld is. Elk rolprompt is aan zijn eigen agent gekoppeld (`file = true`, dus gedrag onveranderd).
- Open: `agents.role_document_id` en de kolom "Rolprompt" in het teamoverzicht bestaan nog; ze hebben geen functie meer
  behalve het tonen van de link.

---

## 2026-12-30 (II) — Documenten: klaarzetten als bestand of niet

- `documents.file` (boolean, standaard true; migratie `add_file_to_documents_table`): true = de kernel zet het document klaar
  als bestand in `workspace/context/`; false = wel beschikbaar via de API, maar de kernel verwerkt het zelf (bijvoorbeeld in de
  prompt). De handler geeft de aanwijzing, `tick.php` volgt hem.
- `GET /ticks/{tick}/documents` geeft per document ook `file`. `GET /ticks/{tick}/agent`: `documents` is nu een lijst
  `{name, file}` in plaats van alleen namen (nog geen gebruiker).
- Scherm Documenten: kolom en vinkje "Als bestand klaarzetten" (aanmaken en op de documentpagina).
- Nieuw document `context.md` (de beschrijving van het harness en de regels, voor in elke prompt) met `file = false`, bij geen
  enkele agent gekoppeld, `follows_rollback` uit. Wat de kernel ermee doet, is nog niet gebouwd.
- Getest: API-uitvoer, beide schermen (render) en opslaan (teruggedraaid).

---

## 2026-12-30 — De agent kan zijn eigen dispatches en chats teruglezen

- `GET /api/agent/dispatches` (recht `dispatch.read`): de eigen dispatches van de agent van de tick die loopt, nieuwste
  eerst, met prompt, status, `session_id` en antwoord. Standaard `juno.agent_dispatch_limit` (5, `JUNO_AGENT_DISPATCH_LIMIT`);
  `?limit=` (hoogstens 50) en `?before=<id>` om verder terug te lezen. Nooit de dispatches van een collega.
- `GET /api/agent/chats` (zelfde recht): de eigen chats, laatst gebruikt eerst, met aantal dispatches, eerste en laatste
  tick en `current` (de chat die de volgende dispatch voortzet, `Agent::getSessionId()`).
- Eigenaarschap: geen nieuwe tabel of kolom. `dispatches.agent_id` bestond al; een chat is een `session_id` en is van de
  agent van wie de dispatches hem dragen (de kernel zet alleen de eigen chat voort). Een eigen `chats`-tabel komt pas als
  chats eigenschappen krijgen (naam, reden, status).
- Nieuw recht `dispatch.read` in `ApiToken::ABILITIES`; token `juno` heeft het gekregen. `facilities.md` (document 12)
  beschrijft de twee endpoints.
- `POST /api/agent/dispatches` (recht `dispatch.request`): een agent **vraagt** een Claude Code-opdracht aan. De handler start
  niets (dat doet alleen de kernel, pull-model): de dispatch krijgt het nieuwe event `Requested` en de kernel voert hem uit
  na de huidige opdracht van de tick; het antwoord leest de agent bij zijn volgende tick. Body `{prompt, chat?}`; `chat` =
  `current` (standaard), `new` of de `session_id` van een eigen chat. Prompt hoogstens 30.000 tekens (argv-limiet), hoogstens
  `juno.agent_dispatch_requests_per_tick` (3) aanvragen per tick (409), vreemde of onbekende chat 422.
- Migratie: `dispatches.resume_session_id` (nullable): de chat die de kernel moet voortzetten.
- Levenscyclus: `Requested → Started | Abandoned`. Een aangevraagde opdracht die na `tick_abandon_after` nog op Requested
  staat, wordt Abandoned (`Dispatch::abandonStale()`).
- Kernel-routes (recht `kernel`): `GET /ticks/{tick}/dispatches/requested` en `POST /dispatches/{dispatch}/start`
  (Requested → Started, antwoord met `timeout_seconds`). **De kernel gebruikt ze nog niet**, dus `dispatch.request` is bewust
  nog niet aan token `juno` gegeven en `facilities.md` noemt de aanvraag nog niet.
- Getest via de HTTP-kernel in een teruggedraaide transactie: 409 zonder lopende tick, 403 zonder recht, standaard 5,
  `limit`, `before`, 422 bij `limit=99`, collega's blijven onzichtbaar, huidige en oude chat.

---

## 2026-12-29 — Een niet-geclaimde tick blijft niet meer eindeloos open staan

- Probleem: `schedule()` zet geen tick klaar zolang er een open tick is, en `abandonStale()` kijkt alleen naar
  Claimed. Een tick die nooit geclaimd werd (cron uit, kernelfout vóór de claim) blokkeerde Juno dus stil.
- `Tick::cancelStale()` + scheduler-taak `ticks:cancel-stale` (vóór `abandon-stale`): een Scheduled tick ouder dan
  `juno.tick_claim_after` (10 min, `JUNO_TICK_CLAIM_AFTER`) krijgt `Canceled` en Lucas krijgt een mail. Niet tijdens
  een pauze. Een Canceled tick telt, net als Failed, mee als head: de rol ervan wordt overgeslagen.
- Getest in een teruggedraaide transactie: 15 min oud → Canceled, 5 min oud → blijft Scheduled, gepauzeerd → niets.
- Hoort bij kernel-commit "tick.php: lock tegen twee ticks tegelijk".

---

## 2026-10-28 (III) — Interface: Team en Inbox

- **Team** (`/team`): per teamlid de rol, rolprompt, aantal ticks, laatste tick, de chat (sessie die de volgende
  tick voortzet) en het ritme (ticks sinds compact en recap). Per agent (`/team/{agent}`): samenvatting en de
  documenten die de kernel klaarzet bewerken, "Nieuwe chat bij de volgende tick" (`SessionReset` met reden),
  events, laatste dispatches en berichten.
- **Inbox** (`/inbox`): berichten van en aan Lucas, of (`?view=all`) al het berichtenverkeer van het team; een
  bericht aan een agent versturen (zonder tick; de agent krijgt het bij zijn volgende tick).
- Getest via de HTTP-kernel in een teruggedraaide transactie: alle pagina's 200, versturen, nieuwe chat en
  opslaan werken; een bericht aan Lucas zelf wordt geweigerd.

---

## 2026-10-28 (II) — Het team: agents, berichten, agent-API

- Nieuwe tabellen: `agents` (naam, `kind` Agent/Human, `role`, rolprompt als document, `summary`), `agent_events`
  (`SessionReset`, `Compacted`, `Recapped`; geen status, de kernel rekent er het ritme mee uit), `agent_documents`
  (wat de kernel per agent klaarzet) en `agent_emails` (zonder gelezen-status: nieuw is wat binnenkwam tussen de
  Claimed van de vorige tick van de ontvanger en die van deze tick). `dispatches.agent_id`: de Claude Code-chat van
  een agent is de `session_id` van zijn laatste geslaagde dispatch na de laatste `SessionReset`.
- Het team (migratie `create_team`): Onderzoeker, Experimenteerder, Doener, Reflecteerder en Lucas (Human). Elke
  agent krijgt `facilities.md`, `mission.md` en `general_backlog.md`; de Onderzoeker ook
  `theoretical_framework_backlog.md`. Rolprompts `role_*.md` en `facilities.md` volgen een rollback niet; alleen
  `role_abstraction.md` heeft al inhoud. `facilities.md` vervangt `workspace/tools/README.md`.
- Kernel-API: `GET /api/ticks/{tick}/agent` (agent, rolprompt, documenten, team, sessie, ticknummer, start,
  ticks sinds compact/recap, nieuwe berichten), `POST /api/agents/{agent}/events`; `POST .../dispatches` neemt
  `agent_id`.
- Agent-API (token `juno`, nieuwe rechten `journal.read`, `journal.write`, `email.read`, `email.send`):
  `GET|POST /api/agent/journal`, `GET|POST /api/agent/emails`. Afzender en tick vult de server in (de agent van
  de tick die loopt); zonder lopende tick 409. Hoogstens één bericht per ontvanger per tick (409).
- Instellingen: `tick_interval` 120, `dispatch_timeout` 60, `tick_abandon_after` 90 (ruimte boven de time-out).
- Getest in een teruggedraaide transactie (HEAD bleef 219): alle routes, 401/403/409/422, nieuwe berichten per tick.

---

## 2026-10-28 — Mail bij een opgegeven tick

Geeft de scheduler een tick op (`Abandoned`: de kernel meldde niet af binnen `tick_abandon_after`), dan krijgt
Lucas een mail, met een link naar de tick. Juist dan kan de kernel zelf niet mailen. Handmatig opgeven
(`juno:abandon`, de interface) mailt niet. Nieuw `App\Support\MailLucas` met de vaste ontvanger;
`MailController` gebruikt die ook. Een mislukte mail breekt de scheduler niet (`trySend`, gelogd).
Getest met een testtick (daarna weggehaald): opgegeven, mail afgeleverd.

---

## 2026-10-25 (II) — Library: geen onderwerp meer op aantekeningen

`source_notes.topic` is weg (op voorstel, na Lucas' bezwaar dat het te streng voelde). Een samenvatting gaat
over de bron, niet over een onderwerp; en een tekstlabel in de database loopt stil uit de pas met de
`tf_`-bestanden zodra een onderwerp wordt gesplitst of hernoemd. De koppeling staat nu alleen in het
raamwerk zelf, als bronvermelding `[bron 12]`: de tekst verwijst naar de index, niet andersom.

Aangepast in de bestaande migratie; de drie library-tabellen opnieuw aangemaakt (ze waren leeg). API:
`topic` weg uit aantekeningen en uit de filters van `/sources` en `/notes`. Interface: onderwerpfilter weg.
`tools/README.md` in de workspace beschrijft de bronvermelding. Getest: API en pagina's.

---

## 2026-10-25 — Tokens met rechten, rollen per tick, library, mail

**Tokens** (`api_tokens`, `api_token_abilities`, `api_token_events`): elk token heeft eigen rechten (`kernel`,
`library.read`, `library.write`) en een levenscyclus `Issued` → `Revoked`. Middleware `juno.ability:<recht>`
vervangt `AuthenticateJunoToken` (401 bij een ongeldig of ingetrokken token, 403 zonder het recht). Het
kernel-token is overgenomen uit `JUNO_API_TOKEN_HASH` (blijft in `.env`, alleen voor een verse database).
Token `juno` (library lezen en schrijven) staat in `/home/juno/workspace/.juno-token` (`root:juno`, 440).
**Fout gevonden vóór de omzetting:** de migratie gaf het kernel-token eerst geen rechten (omschrijvingen in
plaats van namen); hersteld voordat de routes omgingen, dus de kernel heeft niets gemerkt.

**Rollen per tick** (`ticks.role`, enum `TickRole`): Abstraction → Experimentation → Doing → Reflection → …
De rol van een nieuwe tick is de volgende na die van de parent, ook als de parent mislukte; na een rollback
volgt hij vanzelf het doel. Handmatig klaarzetten (API en interface) kan met een rol. Claim geeft de rol mee.
**Fout gevonden in de test:** `$role` ontbrak in de `use` van de transactie-closure in `Tick::schedule()`,
waardoor een gekozen rol werd genegeerd. Hersteld en opnieuw getest.

**Library** (`sources`, `source_notes`, `source_note_versions`): bronnen bewerkbaar, DOI/ISBN/URL genormaliseerd
en uniek; aantekeningen per TF-onderwerp met versies. API onder `/api/library` (zie `tools/README.md` in de
workspace). Het tick-id vult de server in (`Tick::current()`). Interface: pagina Library (zoeken, filter op
onderwerp, bron met aantekeningen en eerdere versies, verwijderen) en Instellingen → API-tokens.

**Mail**: `POST /api/mail` (recht `kernel`) met `{subject, html}`; vaste ontvanger `lrjohnston@protonmail.com`.

**Getest:** kernel claimt met zijn token via de nieuwe middleware; fout token 401; Juno-token leest de library
(200) en mag niet claimen (403); de hele library-API (dubbel via DOI- en URL-varianten, versies, onderwerp
hernoemen, verwijderen met cascade); rollen in de cyclus en met een gekozen rol; mislukte tick met mail;
alle pagina's 200; token uitgeven, rechten wijzigen (403 → toegelaten), intrekken (401). Testdata opgeruimd.

---

## 2026-10-24 (VII) — Gebruikersinterface

Volledige interface op het gewone theme (`theme.css` + `public/css/app.css`), achter SSO. Alleen gebruikers in
`users` komen binnen (nu alleen Lucas). Tijden in Amsterdamse tijd, met UTC als tooltip.

| Pagina | Wat |
|---|---|
| **Overzicht** (`/`) | Juno actief of gepauzeerd, open tick, HEAD, volgende tick, totalen en kosten van vandaag; pauzeren/hervatten (met reden), tick nu klaarzetten; laatste ticks, dispatches en pauzes. |
| **Ticks** | Lijst met parent, status, aantallen (meer dan één kind = begin van een branch); per tick de levenscyclus, route terug, kinderen, dispatches, journal en documentversies; annuleren (Scheduled), opgeven (Claimed) en terugdraaien (Finished, met de reden waarom het nog niet kan). |
| **Documenten** | Stand bij HEAD, aanmaken (naam wordt een bestand in `workspace/context`), `follows_rollback` aan/uit, nieuwe versie (hangt aan HEAD), geschiedenis met oude versies. |
| **Journal** | Wat de kernel meekrijgt (het window, over alle branches) en alle entries per tick. |
| **Dispatches** | Lijst met status, duur en kosten; per dispatch prompt, uitvoer, sessie-id en levenscyclus. |
| **Instellingen** | De vier instellingen uit `settings`, met uitleg en de `.env`-waarde; weigert opgeven-na ≤ dispatch-time-out. |

Controllers in `App\Http\Controllers\Ui`; `Tick` kreeg `children()` en `documentVersions()`. `home.blade.php` vervangen
door `dashboard.blade.php`.

**Fout tijdens het bouwen:** `routes/web.php` stond er een minuut eerder dan de controllers waarnaar hij
verwijst. Van 19:24:31 tot 19:25:02 UTC gaf daardoor elk verzoek een 500 ("Invalid route action"), ook de
claim-ronde van de kernel en één scheduler-ronde. Er stond geen tick klaar, dus zonder gevolgen. Les:
eerst de controllers, dan de routes.

**Getest:** alle pagina's 200 met echte data; zonder login 302 naar `/login`, POST zonder sessie 419. Acties:
instellingen opslaan en de weigering, document aanmaken/versie/`follows_rollback`, ongeldige naam geweigerd,
pauzeren, tick klaarzetten tijdens pauze geweigerd, rollback naar 34 (gaf een tick met parent 34), annuleren,
hervatten. Testdata daarna weggehaald.

---

## 2026-10-24 (VI) — Dispatches: Claude Code-opdrachten van de kernel

- **Tabellen** `dispatches` (`tick_id` nullable voor later, `prompt`, `permission_mode`), `dispatch_events`
  (levenscyclus) en `dispatch_results` (één keer geschreven: `session_id`, `output`, `exit_code`, `cost_usd`,
  `duration_ms`, `num_turns`). Geen statuskolom.
- **Labels** (`DispatchEventLabel`): `Started` → `Finished` | `Failed` | `TimedOut` | `Abandoned`.
- **Model `Dispatch`**: `getStatus()`, `setStatus()`, `isOpen()`, `result()`; `Dispatch::abandonStale()` geeft
  opdrachten op die na `dispatch_timeout` + 5 minuten nog `Started` zijn (de kernel is dan waarschijnlijk
  gecrasht); draait elke minuut in de scheduler. `DispatchResult` is onveranderlijk.
- **API**: `POST /api/ticks/{tick}/dispatches` (→ `{id, timeout_seconds}`, meteen `Started`),
  `POST /api/dispatches/{dispatch}/events` en `POST /api/dispatches/{dispatch}/result` (één keer; daarna 409).
- **Instellingen**: `juno.dispatch_timeout` = 15 (nieuw, met rij in `settings`); `juno.tick_abandon_after`
  van 25 naar **60** (config, `.env` en de rij in `settings`), zodat een tick niet wordt opgegeven terwijl
  Claude nog draait.

**Getest** (testtick, daarna opgeruimd): echte Claude zonder login → `Failed` ("Not logged in"); nep-Claude
→ `Finished` met sessie en kosten, en draaide als juno in de workspace; nep-Claude die bleef hangen, met een
achtergrondkind → `TimedOut` na 1 minuut, zonder weesprocessen; vastgelopen dispatch → `Abandoned`;
dubbel resultaat en dubbel afmelden → 409, verkeerd label en verkeerde permissiemodus → 422.

**Let op, gebeurd tijdens het testen:** de testtick was even de nieuwste tick, waardoor de echte tick van
13:30 (23) hem als parent kreeg. Rechtgezet: tick 23 heeft parent 21, de testtick is weg.

---

## 2026-10-24 (V) — Handmatig een tick draaien en de geschiedenis legen

- **`POST /api/ticks`**: zet nu een tick klaar, los van het interval (voor `kernel/run-tick.php`). Zelfde
  regels als de scheduler; gepauzeerd of een open tick → 409 met de reden.
- **`juno:clear-ticks [--force]`**: leegt `ticks`, `tick_events`, `document_versions` en `journal_entries`
  (ids beginnen weer bij 1). Documenten, settings en `juno_events` blijven. Vraagt om bevestiging en
  weigert als er een tick open staat, tenzij `--force`.
- Besluiten van Lucas verwerkt in `BACKLOG.md`; de e-mailhelper staat op de backlog.

**Getest:** `run-tick.php` → tick 63 (parent 62) `Scheduled → Claimed → Finished`; tijdens pauze en met een
open tick 409 met de juiste reden. `juno:clear-ticks` weigerde bij een open tick en verwijderde niets zonder
bevestiging; het echte legen getest op een tijdelijke SQLite-database (daarna: 0 ticks, documenten en
settings bleven, nieuwe tick kreeg id 1). Testticks 63–64 en de juno-events weggehaald.

---

## 2026-10-24 (IV) — Review stap 1-4 (dispatch 4 van 4)

### Doorgedraaid, met echte acties
Testticks 43–46 via de echte keten (scheduler-methodes, HTTP-API via de kernel-helper, artisan):
drie ticks a → b → c (elk claim, document, journal, `Finished`); rollback zonder pauze geweigerd;
pauze → rollback naar b gaf tick 46 met parent 44; claim tijdens pauze gaf niets; na hervatten claimde
de kernel tick 46. Die zag `state = "b"` (`follows_rollback = true`) en `mission = m3` (`false`), en het
journal bevatte nog "fout in tick c" uit de oude branch. Voorouders van 46: 46 → 44 → 43 → 42 → 35 → 29 → 24.
`tick.log` bleef leeg. Testdata daarna weggehaald.

### Tegen de afspraken
- Elke `Schema::create` begint met `id()` en `timestamps()`: **klopt** (7 tabellen).
- camelCase: **klopt**, geen snake_case-methodes meer in handler of kernel.
- Labels met hoofdletter, events-tabellen in plaats van statuskolommen, geen rechtensysteem, geen
  Claimed-only-regel voor schrijven: **klopt**.

### Afwijkingen van het ontwerp
| # | Afwijking | Bewust? |
|---|---|---|
| 1 | `GET /api/ticks/{tick}/documents` zonder `names` geeft alle documenten; `Api::getDocuments()` heeft `$names` optioneel. | Bewust: een uitbreiding, het ontwerp blijft gewoon werken. |
| 2 | Het claim-antwoord bevat `parent_id`, maar `Api::claimTick()` geeft alleen het id terug. Wie `parent_id` nodig heeft, gebruikt `$api->post('/ticks/claim')`. | Bewust: zo blijft `tick.php` werken; of `claimTick()` een array moet worden is aan Lucas. |
| 3 | Een geweigerde rollback gooit `InvalidTickTransition`, ook als de reden de pauze is (geen tick-overgang). | Per ongeluk-achtig, maar onschuldig: de melding is duidelijk. Niet aangepast. |
| 4 | `Tick::head()` is de laatste tick, ook als die `Failed`, `Abandoned` of `Canceled` is. Een volgende tick bouwt dus voort op een mislukte tick, inclusief de documentversies die die nog schreef. | Precies volgens het ontwerp, maar dat gevolg is niet besproken: open vraag. |
| 5 | Ticks 1–24 hebben geen parent (van vóór `parent_id`). | Bekend uit stap 2: open vraag. |
| 6 | Geen automatische tests; `tests/` bevat alleen de voorbeeldtests van Laravel. Alles is met de hand doorgetest. | Niet in het ontwerp; groter werk, niet aangeraakt. |
| 7 | `.env` heeft `APP_LOCALE=en` (`.env.example` zegt `nl`), dus validatiefouten zijn Engels ("The entries field is required."). `LOG_LEVEL=debug` in productie. | Uit de bootstrap, niet uit dit ontwerp. Niet aangepast. |

### Meteen opgelost
- `config/juno.php`: commentaar noemde nog `/home/juno/tick.php` en `/home/juno/.juno-token`; nu
  `kernel/tick.php` en `.kernel-token`.
- `BACKLOG.md`: de tabel "Afgerond" bijgewerkt met stap 1–4.

---

## 2026-10-24 (III) — Stap 4: Journal (dispatch 3 van 4)

- **Instelling `juno.journal_window`** (`JUNO_JOURNAL_WINDOW`, standaard 10) in `config/juno.php`, `.env`,
  `.env.example` en als rij in `settings` (migration), net als de andere twee.
- **Tabel `journal_entries`** (`tick_id`, `content`). Model `JournalEntry`; `Tick->journalEntries()`.
- **`JournalEntry::window()`**: de entries van de chronologisch laatste `journal_window` ticks (op id,
  over alle branches heen, dus niet langs de parent-route), op volgorde van tick en daarbinnen van entry.
- **API**: `GET /api/journal` → `{journal_window, entries: [{id, tick_id, content, created_at}]}`;
  `POST /api/ticks/{tick}/journal` met `{entries: [{content}, …]}` → 201 `{ids}`, in één transactie.
- **Kernel**: `Api::getJournal()` en `Api::addJournalEntries(int $tickId, array $entries)`.

**Getest** met testticks 36–41 (36→37→38→39, en 40 met parent 37 als rollback, 41 na 40) en een tijdelijk
window van 3: het journal gaf de entries van 39, 40 en 41, dus ook de fout uit tick 39 van de oude branch.
Twee entries in één aanroep; lege lijst, ontbrekende en lege inhoud → 422; onbekende tick → 404, alle met
tick-id in `tick.log`. Testdata, testregels en het tijdelijke window (terug naar 10) zijn opgeruimd.

---

## 2026-10-24 (II) — Stap 3: Documents (dispatch 2 van 4)

- **Tabellen** `documents` (`name` uniek, `follows_rollback`) en `document_versions` (`document_id`,
  `tick_id` verplicht, `content` longText).
- **`Document->getVersion(Tick)` / `getContent(Tick)`**: bij `follows_rollback = true` de nieuwste versie
  van een tick uit `$tick->getAncestors()`, anders de nieuwste versie overall. Geen versie: `null`.
- **`Document->setContent($content, Tick)`**: gelijk aan de stand bij die tick → geen nieuwe versie (de
  bestaande komt terug); naam op `.json` → eerst `json_validate()`, anders `InvalidDocumentContent`.
- **`DocumentVersion` is onveranderlijk**: een update gooit een `LogicException`.
- **API**: `GET /api/ticks/{tick}/documents?names[]=…` (zonder `names`: alle documenten) geeft per naam
  `{content, version_id, tick_id}` of `null`; onbekende naam → 404. `POST /api/ticks/{tick}/documents/{name}`
  met `{content}` → 201 (nieuwe versie) of 200 (`created: false`); ongeldige JSON → 422; onbekend → 404.
- **Kernel**: `Api::getDocuments(int $tickId, array $names = [])` en `Api::setDocument(int $tickId, string $name, string $content)`.

**Getest:** het rollback-voorbeeld uit de chat met testticks 30–34 (route 33→32→31→30, en 34 met parent
31): tick 34 zag `"b"`, tick 33 `"d"`; het document met `follows_rollback = false` zag bij tick 34 de
nieuwste versie `d`. Gelijke inhoud gaf geen nieuwe versie; ongeldige JSON en een update van een versie
werden geweigerd; een nieuwe versie bij tick 34 veranderde niets voor tick 33. Via de kernel-helper over
HTTP: lezen per tick, alle documenten, nieuw/gelijk/lege inhoud, 422 en twee keer 404 (die drie fouten
kwamen met `[tick 34]` in `tick.log`). Testdata en de testregels in `tick.log` zijn weggehaald.

---

## 2026-10-24 — Stap 2: parent, Canceled, pauze en rollback (dispatch 1 van 4)

- **`ticks.parent_id`** (nullable FK naar `ticks`, geen `branch`-kolom). `Tick::head()` is de laatste tick
  op id; `Tick::schedule()` geeft die als parent mee. `getParent()` en `getAncestors()` (de tick zelf, dan
  zijn parent, enzovoort). Het claim-antwoord bevat nu `{id, parent_id}`.
- **Label `Canceled`**, alleen na `Scheduled`.
- **`set_status()` heet nu `setStatus()`**, overal.
- **Pauze**: tabel `juno_events` (`label`, `description`, `happened_at`), enum `JunoEventLabel` (`Paused`,
  `Resumed`), model `JunoEvent` en klasse `App\Juno` met `isPaused()`, `pause()` en `resume()`. Pauzeren
  terwijl Juno al gepauzeerd is (of hervatten terwijl hij loopt) geeft `InvalidJunoTransition`.
  Zolang Juno gepauzeerd is, doen `Tick::schedule()` en `Tick::claimNext()` niets.
- **`Tick::rollbackTo($target, $description)`**: alleen als Juno gepauzeerd is, er geen tick open staat en
  het doel `Finished` is. Zet direct een tick klaar met het doel als parent ("Rollback naar tick N: …");
  die start pas na hervatten.
- **Artisan**: `juno:pause {description}`, `juno:resume {description}`, `juno:cancel {tick} {description}`,
  `juno:abandon {tick} {description}`, `juno:rollback {tick} {description}`.

**Getest met echte acties:** schedule met head als parent en claim met `parent_id`; rollback zonder pauze,
met een open tick en naar een `Canceled` tick geweigerd; dubbel pauzeren en hervatten geweigerd;
`schedule()` en claim tijdens pauze leveren niets op; cancel (en dubbel cancel geweigerd); rollback naar
tick 24 gaf tick 27 met parent 24, zodat tick 24 twee kinderen had (25 en 27); die werd pas na hervatten
geclaimd; abandon van een geclaimde tick. `tick.log` bleef leeg. Testticks 25–28 en de juno-events zijn
daarna weggehaald.

---

## 2026-10-23 — 401 met tekst

De token-middleware geeft bij een 401 nu "Ongeldig of ontbrekend token." mee, zodat `tick.log` van de
kernel zegt wat er misging in plaats van een lege melding.

---

## 2026-10-22 — Settings, ticks en de tick-API

**Settings**
- `config/juno.php`: `tick_interval` (30 min, `JUNO_TICK_INTERVAL`) en `tick_abandon_after`
  (25 min, `JUNO_TICK_ABANDON_AFTER`). Daarnaast `api_token_hash` (`JUNO_API_TOKEN_HASH`); dat is
  een geheim, dus geen setting.
- Tabel `settings` (`key` = volledige config-sleutel, `value` als JSON). `AppServiceProvider::boot()`
  laadt alle rijen bij elke bootstrap in `config()`; de database gaat boven `config/` en `.env`.

**Ticks: geen statuskolom, maar events**
- `ticks` bevat alleen `id` en timestamps. De levenscyclus staat in `tick_events` (`tick_id`, `label`,
  `description`, `happened_at`). `happened_at` is wanneer het gebeurde; dat kan van `created_at` afwijken.
- Labels (enum `TickEventLabel`): `Scheduled` → `Claimed` → `Finished` | `Failed` | `Abandoned`.
- `Tick->getStatus()` geeft het laatste event (op `happened_at`, dan `id`). `Tick->set_status([...])`
  bewaakt de volgorde en weigert een event dat vóór de huidige status zou liggen.
  `Tick->isOpen()` zegt of de status `Scheduled` of `Claimed` is.

**Twee crons naast elkaar**
- Scheduler (`lrjsites`, elke minuut): eerst krijgen geclaimde ticks zonder afsluiting na
  `tick_abandon_after` minuten het event `Abandoned`. Daarna komt eens per `tick_interval` minuten
  (vanaf de Unix-epoch) een tick met `Scheduled`, maar alleen als er geen tick open staat.
- `/etc/cron.d/juno-tick` (root): elke minuut, na `sleep 30`, `/home/juno/kernel/tick.php` als `lrjohnst`
  (de kernel), met `kernel/Api.php` als client. Geen logbestand.

**API** (`routes/api.php`, Bearer-token, alleen de SHA-256 staat in `.env`)
- `POST /api/ticks/claim`: `200 {id}` of `204`. Met `lockForUpdate` in een transactie.
- `POST /api/ticks/{tick}/events`: `{label, description, happened_at}`. Alleen `Finished` of `Failed`;
  een verkeerde volgorde geeft `409`.
- HTTP in plaats van een console command: juno mag `.env` niet lezen en geen sudo naar `lrjsites` krijgen.

**Getest**: 401 zonder of met fout token; `204` als er niets klaarstaat; geen tweede tick zolang er
één open staat; de stub haalt een tick op en sluit af met `Finished`; dubbel afsluiten geeft `409`;
`Claimed` posten geeft `422`; opgeven na 25 minuten werkt. Testticks zijn daarna weggehaald.

`settings` opnieuw aangemaakt met de nieuwe kolomvolgorde (`migrate:refresh` op alleen de twee
settings-migraties; de rijen zijn 30 en 25).

Afspraak: elke nieuwe migration begint met `$table->id();` en `$table->timestamps();`.

---

## 2026-10-19 — Bootstrap

- Nieuwe app uit `laravel-template` op `juno.lucasjohnston.nl`, draait op de `lrjsites`-pool
  in `/home/lrjsites/juno.lucasjohnston.nl/`.
- Packages: `lucasjohnston/laravel-sso` en `lrjohnst/laravel-ui-theme`, zonder het chat-package.
- SSO als autonome login-app op cookiedomein `.lucasjohnston.nl`.
- Database `lrj_juno` met eigen gebruiker `lrj_juno@127.0.0.1`.
- Nginx-vhost + Let's Encrypt, HTTP→HTTPS met 308.
- Verder vanille: geen eigen routes, modellen of views.
