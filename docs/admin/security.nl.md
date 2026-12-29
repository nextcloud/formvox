# Beveiligings-gids

Deze gids beschrijft beveiligings-features en best practices voor FormVox-beheerders.

## Toegangscontrole

### Nextcloud-permissies

FormVox respecteert het Nextcloud-permissie-systeem:

| Permissie | Kan bekijken | Kan bewerken | Kan delen | Kan verwijderen |
|-----------|--------------|--------------|-----------|------------------|
| Read | Ja | Nee | Nee | Nee |
| Edit | Ja | Ja | Nee | Nee |
| Share | Ja | Ja | Ja | Nee |
| Delete | Ja | Ja | Ja | Ja |

### File-based beveiliging

Omdat formulieren bestanden zijn:

- Standaard Nextcloud-bestand-permissies gelden
- Encryptie (inclusief E2E) wordt ondersteund
- Delen volgt bestand-deel-regels

### Formulier-niveau-permissies

Binnen FormVox:

- **Resultaten bekijken** — wie kan antwoorden zien
- **Formulier bewerken** — wie kan vragen wijzigen
- **Delen beheren** — wie kan toegang wijzigen

## Beveiliging van publieke formulieren

### Wachtwoord-bescherming

Voeg een wachtwoord toe aan publieke formulieren:

1. Open formulier-instellingen → Delen
2. Schakel **Wachtwoord-bescherming** in
3. Stel een sterk wachtwoord in
4. Deel het wachtwoord apart van de link

**Best practices:**

- Gebruik unieke wachtwoorden per formulier
- Wijzig wachtwoorden periodiek
- Neem het wachtwoord niet op in dezelfde mail als de link

### Wie een openbare link mag maken

Sinds 1.6.0 volgt FormVox de instellingen van Nextcloud voor openbare links, dezelfde
instellingen als voor een openbare deellink in Bestanden. Alleen wie van Nextcloud
deellinks mag maken, kan de antwoord-link van een formulier maken of vervangen door een
nieuwe. Onder **Instellingen → Beheer → Delen** vraagt dat:

- **Sta gebruikers toe om te delen via een link en e-mail** aan;
- de persoon niet in een groep onder **Sta deze groepen niet toe om deellinks te maken**;
- onder **Beperk delen op basis van groepen**: de persoon niet in een uitgesloten groep,
  of, bij een lijst van toegestane groepen, wel in een toegestane groep.

Anders antwoordt **Create response link** met *Public links are not allowed* (in het
Nederlands: *Openbare links zijn niet toegestaan*), en mislukt **Replace with a new
link**. Vóór 1.6.0 keek FormVox niet naar deze instellingen, dus de melding kan na de
update voor het eerst verschijnen.

FormVox kijkt alleen naar degene die de link maakt of vervangt, niet naar de
respondenten. Wil je openbare links voor de meeste accounts dichthouden, sta ze dan alleen
toe voor de groepen die formulieren beheren. Dit geldt ook voor formulieren waarbij
respondenten moeten inloggen, of waarvan de link beperkt is tot gebruikers of groepen:
ook die bereiken respondenten via de antwoord-link.

De configuratie-presets (`config_preset`) veranderen deze instellingen niet. Uitlezen
op de commandoregel:

```bash
occ config:app:get core shareapi_allow_links
occ config:app:get core shareapi_allow_links_exclude_groups
occ config:app:get core shareapi_exclude_groups
occ config:app:get core shareapi_exclude_groups_list
```

Een lege uitkomst betekent de standaard: deellinks toegestaan en geen groepen
uitgesloten.

### Linkwachtwoord verplicht door Nextcloud

Sinds 1.6.0 volgt FormVox de regels van Nextcloud voor wachtwoorden op openbare links,
dezelfde regels als voor een openbare deellink in Bestanden:

- **Dwing wachtwoordbeveiliging af** onder **Instellingen → Beheer → Delen**: staat die
  aan, dan krijgt een nieuwe antwoord-link een gegenereerd wachtwoord, één keer getoond
  aan degene die de link maakt, en kan het wachtwoord er niet meer af. Links die al
  bestonden voordat de instelling aan ging, blijven werken zoals ze zijn, zonder
  wachtwoord, tot iemand er een instelt.
- **Wachtwoordbeleid:** een wachtwoord dat iemand instelt, moet voldoen aan het
  wachtwoordbeleid van Nextcloud voor delen (de app `password_policy`), en een
  gegenereerd wachtwoord komt uit die app als die aan staat.
- **Vraag altijd naar een wachtwoord** gebruikt FormVox niet: zonder afdwingen blijft
  het wachtwoord op de link van een formulier optioneel.

Dit geldt ook voor formulieren waarbij respondenten moeten inloggen, of waarvan de link
beperkt is tot gebruikers of groepen. Respondenten loggen dan in én vullen het
wachtwoord in.

#### Standaard aan bij een configuratie-preset

Vanaf Nextcloud 32 zetten de presets School, Universiteit, Hostingbedrijf, Kleine
organisatie en de twee grotere organisaties (`config_preset` 4 t/m 9 in `config.php`)
**Dwing wachtwoordbeveiliging af** aan, tenzij een beheerder die instelling zelf heeft
gezet. **Vraag altijd naar een wachtwoord** blijft dan uit, dus de instellingenpagina
toont **Dwing wachtwoordbeveiliging af** als aan, maar grijs.

Afdwingen uitzetten:

1. Ga naar **Instellingen → Beheer → Delen**
2. Zet **Vraag altijd naar een wachtwoord** aan; pas dan is de schakelaar eronder te
   wijzigen
3. Zet **Dwing wachtwoordbeveiliging af** uit
4. Zet **Vraag altijd naar een wachtwoord** weer uit als je dat niet wilt voor Bestanden

Dit verandert de regel voor elke openbare link op je Nextcloud, niet alleen voor
FormVox.

#### Groepen uitzonderen

Wil je afdwingen houden voor de meeste gebruikers, maar niet voor wie de formulieren
beheert, voeg hun groepen dan toe onder **Sluit groepen uit van wachtwoordvereisten**.
FormVox kijkt naar de groepen van degene die de link maakt of wijzigt, niet naar die van
de respondenten. Het veld verschijnt alleen als `config.php` dit bevat:

```php
'sharing.allow_disabled_password_enforcement_groups' => true,
```

en is, net als de schakelaar erboven, alleen te wijzigen zolang **Vraag altijd naar een
wachtwoord** aan staat.

### Vervaldatums

Stel automatische verloop in:

1. Open formulier-instellingen → Delen
2. Schakel **Vervaldatum** in
3. Kies datum en tijd

Na verloop:

- Link geeft een error terug
- Bestaande antwoorden blijven bewaard
- Reactiveer door de datum te verwijderen of verlengen

### Toegangs-beperkingen

Beperk wie publieke formulieren kan benaderen:

1. Schakel **Toegang beperken** in
2. Selecteer toegestane gebruikers/groepen
3. Gebruikers moeten inloggen om in te dienen

Use-cases:

- Interne enquêtes met publieke-stijl URL
- Afdelings-specifieke formulieren

## Rate limiting

Bescherm tegen spam en misbruik.

### Inzending-rate-limits

Voor elk formulier gelden dezelfde limieten; een formulier heeft geen eigen instelling:

- **Per netwerk:** de rate limiter van Nextcloud neemt hooguit 25.000 inzendingen per uur aan uit één netwerk, dat is
  één IPv4-adres of één IPv6-/56, ingelogd of niet. Bestanden uploaden: 2.500 per uur per netwerk.
- **Invullers die niet zijn ingelogd** lossen bij elke inzending een rekenpuzzel (ALTCHA) op in hun browser. Elke
  browser doet zijn eigen werk, dus veel mensen achter één schoolnetwerk zitten elkaar niet in de weg. De puzzel wordt
  zwaarder bij een formulier met meer dan 1.500 inzendingen per uur, en nog eens boven 10.000.
- **Ingelogde invullers** lossen geen puzzel op. Typen ze voor hun bevestiging een ander adres dan het eigen adres van
  hun account, dan telt elke inzending ook mee voor 25.000 per uur per account.

### Configuratie

De limieten werken via de rate limiting van Nextcloud, die aan staat tenzij `ratelimit.protection.enabled` op `false`
staat in `config.php`. Die telt in Redis als dat de gedeelde geheugencache van Nextcloud is, anders in de database. Een
beheerder kan het aantal per netwerk voor inzendingen veranderen met `ratelimit_overwrite` voor de route
`formvox.public.submit`; het aantal per account blijft 25.000.

### Geblokkeerde requests

Boven een limiet antwoordt Nextcloud met `429` en wordt er niets bewaard; het formulier zegt "Verzenden van reactie
mislukt" en de invuller kan het later opnieuw proberen. Een inzending zonder geldig antwoord op de puzzel wordt
geweigerd met "Controle mislukt. Vernieuw de pagina."

### Geweigerde inzendingen in het log

Om te zien waarom invullers worden geweigerd, kan FormVox één regel op debugniveau schrijven voor elke openbare
inzending of upload die definitief wordt geweigerd: het bestands-id van het formulier en de reden `form_not_open`,
`form_closed`, `form_full`, `already_answered` of `forbidden`. Een fout antwoord, een geweigerd bestand, een
ontbrekend linkwachtwoord, een mislukte spamcontrole, een verlopen sessie (`login_required`) en een rate limit krijgen
geen regel, want daarop volgt vaak binnen een minuut een aangenomen antwoord dat er op tijd aan te koppelen is. Een
aangenomen inzending komt nooit in het log, en FormVox zet geen antwoorden, antwoord-id's, sleutels of e-mailadressen in de regel. Nextcloud
voegt het adres, de browser, het account, de tijd en de URL van het verzoek toe, en die URL bevat het deeltoken van de
link.

De regel wordt alleen geschreven op logniveau debug. Zet hem aan voor alleen FormVox, en alleen kort terwijl je een
probleem uitzoekt, met in `config.php`:

```php
'log.condition' => [
    'apps' => ['formvox'],
],
```

Haal het daarna weer weg. **Zet nooit heel Nextcloud op debug** (`loglevel` 0) hiervoor: de eigen debugberichten van
Nextcloud, zoals stacktraces van databaselezingen, bevatten dan de antwoorden, het antwoord-id en de accountsleutel naast
het account en het adres.

## Eén antwoord per persoon

Staat **Meerdere inzendingen toestaan** uit, dan hangt wat als één persoon telt af van of invullers inloggen:

| Formulier | Een tweede antwoord |
|-----------|---------------------|
| Anoniem, zonder inloggen | De server herkent geen herhaling en bewaart niets van netwerk of browser. Na een antwoord onthoudt de browser dat hij dit formulier heeft ingevuld: alleen het formulier en de dag, in de lokale opslag van de browser, nooit naar de server gestuurd. Opnieuw geopend in die browser zegt het formulier *Je hebt dit formulier in deze browser al ingevuld.* met een knop **Nog een antwoord versturen**. Een andere browser, een privévenster of gewiste sitegegevens tonen het formulier gewoon. Browsers bewaren de opslag van een ingesloten formulier per site waarop het is ingesloten, dus een formulier dat via de link is ingevuld en daarna op een pagina met het ingesloten formulier wordt geopend (of andersom) toont het formulier. |
| Anoniem, met **Inloggen vereist om te reageren** of beperkt tot gebruikers of groepen | Eén antwoord per account. FormVox legt vast dat een account heeft geantwoord als een sleutelwaarde (een HMAC van formulier en account, met het `secret` van de server) in een aparte lijst met alleen het formulier en die waarde, zonder antwoord en zonder tijd. Het antwoord zelf bevat niets dat naar het account wijst. |
| Niet anoniem | Eén antwoord per account; het antwoord legt vast wie antwoordde. |

De lijst staat in de tabel `formvox_keys`, als rijen van soort `a` met rid `-` en created `0`, naast de andere sleutels
van het formulier; kijk daar voor een audit of een verzoek om gegevens. De waarde is de HMAC, of de hash daarvan waar hij
langer is dan de kolom, dus noemt op zichzelf geen account. De lijst wordt ook bijgehouden als meerdere antwoorden mogen, zodat een formulier dat ze niet meer toestaat weet wie al
antwoordde. Eén antwoord verwijderen laat dat account niet opnieuw antwoorden, want de lijst weet niet welke waarde van
wie was; alle antwoorden verwijderen laat iedereen opnieuw antwoorden.

Wat buiten FormVox ligt kan nog verraden wanneer iemand antwoordde, en zo een account aan een antwoord koppelen: de eigen
rijvolgorde en transactiegegevens van de database (zoals de rij-id's van SQLite of die van PostgreSQL), back-ups en het
toegangslog van de webserver. Bewaar die zo kort als je ze nodig hebt bij formulieren waar anonimiteit telt.

### Voor 1.6.1

Tot 1.6.1 herkende een anoniem formulier zonder inloggen een herhaling aan een sleutelwaarde van netwerkadres en browser
(User-Agent). Achter één bedrijfs- of schooladres met dezelfde browser werd iedereen na de eerste geweigerd
([#176](https://github.com/nextcloud/formvox/issues/176)). Die controle is weg; de waarden die ze bewaarde blijven bij de
oude antwoorden staan, en niets leest ze nog.

Een anoniem formulier met inloggen bewaarde de sleutelwaarde van het account naast elk antwoord. Antwoorden van voor
1.6.1 houden hem daar: wie de database en `config.php` heeft, kan bij zo'n antwoord nog nagaan welk account het gaf. De
waarde telt nog, dus die invullers blijven herkend. Zo'n antwoord verwijderen haalt ook die waarde weg, zodat dat account
opnieuw mag antwoorden, zoals voorheen; alle antwoorden van het formulier verwijderen haalt ze allemaal weg.

## Databescherming

### Antwoord-data

Formulier-antwoorden bevatten potentieel gevoelige data:

**Aanbevelingen:**

- Verzamel alleen noodzakelijke informatie
- Informeer respondenten over data-gebruik
- Stel passende toegangs-permissies in
- Verwijder oude antwoorden regelmatig

### AVG-compliance

Voor EU-compliance:

1. **Privacy-melding** — voeg beschrijving toe die data-gebruik uitlegt
2. **Toestemming** — neem een toestemmings-checkbox op indien vereist
3. **Data-export** — gebruikers kunnen hun data opvragen
4. **Verwijdering** — verwijder antwoorden zodra niet meer nodig

### Data-retentie

Implementeer een retentie-beleid:

1. Exporteer en archiveer oude antwoorden
2. Verwijder antwoorden uit actieve formulieren
3. Documenteer je retentie-periode

## Encryptie

### Server-side encryptie

Het `.fvform`-bestand van FormVox werkt met Nextcloud's server-side encryptie: het wordt at rest versleuteld als elk
ander bestand, transparant voor gebruikers, onder de standaard bestand-encryptie-instellingen.

Sinds 1.6.0 staan de antwoorden en geheimen van een formulier (link-token, link-wachtwoord-hash, API-keys,
webhook-secrets) in de database, en staan de uploads van invullers, huisstijl-afbeeldingen, het ODT-sjabloon en
bewaarde PDF's in FormVox's app-data, buiten de bestanden van elke gebruiker. **Geen van beide wordt gedekt door
Nextclouds server-side bestands-encryptie.** Het `.fvform`-bestand zelf bevat alleen nog de formulier-definitie, dus
er staat weinig meer in dat bestands-encryptie kan beschermen.

De geheimen die in de database staan, worden verzegeld met Nextclouds eigen encryptiesleutel (`FormSecrets`, via
`ICrypto`) voordat ze worden weggeschreven, zodat de database rechtstreeks lezen ze niet in platte tekst blootlegt;
die bescherming geldt niet voor antwoorden of voor de bestanden in app-data.

### End-to-end-encryptie

FormVox is compatibel met E2E-encryptie:

- Formulieren kunnen in E2E-mappen worden opgeslagen
- Content wordt op de client versleuteld
- Server kan formulier-data niet lezen

**Let op:** publieke links werken niet met E2E-versleutelde formulieren. Omdat de antwoorden en geheimen van het
formulier niet meer met het bestand meereizen, geldt dit alleen nog voor de formulier-definitie.

## Nextclouds eigen bestands-lock

FormVox houdt per formulier een eigen lock (een databaserij of cache-key, met een houdtijd van twee minuten) zodat
maar één schrijver tegelijk een formulier aanraakt; `occ formvox:unlock <fileId>` bevrijdt die lock met de hand als
zijn houder werd gedood.

Daarnaast neemt Nextcloud, telkens als FormVox naar het `.fvform`-bestand zelf schrijft, zijn eigen bestands-lock, in
Redis of in de database. Wordt PHP gedood terwijl die bestandsschrijfactie loopt, dan kan Nextclouds lock blijven
staan tot hij verloopt; dat hangt af van de instelling `filelocking.ttl` in `config.php` (standaard: 3600 seconden,
dus één uur). Tot die tijd meldt de editor dat het formulier bezet is, en `occ formvox:unlock` helpt dan niet: dat
bevrijdt alleen FormVox's eigen lock, niet Nextclouds bestands-lock.

Gebeurt dit, dan kan een beheerder wachten tot Nextclouds lock zelf verloopt, of `filelocking.ttl` in `config.php`
verlagen (dit geldt voor bestands-locks in heel Nextcloud, niet alleen voor FormVox) en PHP-FPM/de webserver
herstarten zodat de nieuwe waarde ingaat.

## Audit-logging

### In het auditlog van Nextcloud

Met Nextclouds app **Auditing / Logging** (`admin_audit`) aan schrijft FormVox een regel in het auditlog (`audit.log`
in de datamap, tenzij `logfile_audit` in `config.php` iets anders zegt) wanneer iemand:

- een API-sleutel van een formulier aanmaakt of verwijdert;
- een webhook aanmaakt, de URL ervan wijzigt, hem aan- of uitzet, of verwijdert;
- de openbare link van een formulier maakt of intrekt, het wachtwoord ervan instelt of weghaalt, of de link vervangt
  door een nieuwe;
- alle antwoorden van een formulier verwijdert, met hoeveel het er waren;
- de embed-domeinen, de instellingen voor de import uit Microsoft Forms, telemetrie of de licentiesleutel opslaat;
- de PDF bij de bevestigingsmail voor anonieme invullers aan- of uitzet, of het laden van externe afbeeldingen.

Elke regel noemt het account dat het deed en, bij een formulier, het bestands-id ervan. Geheimen komen er nooit in:
geen API-sleutel, webhookgeheim, linkwachtwoord, deeltoken, client secret of licentiesleutel, en van een webhook-URL
alleen de host. Eén antwoord verwijderen en gebruikers die hun eigen Microsoft-account koppelen krijgen geen regel.

Nextcloud schrijft het auditlog op logniveau info, dus bij de standaardwaarde 2 van `loglevel` blijft het bestand
leeg. Zet `loglevel` in `config.php` op 1 (info), waardoor ook `nextcloud.log` uitgebreider wordt, of laat het staan
en laat alleen het auditlog door, zoals de beheerhandleiding van Nextcloud aanraadt:

```php
'log.condition' => [
    'apps' => ['admin_audit'],
],
```

Dit verhoogt het niveau alleen voor berichten van de app `admin_audit`; de rest van `nextcloud.log` blijft op zijn
niveau. Staat er in `config.php` al een `log.condition`, voeg `admin_audit` dan toe aan de lijst bij `apps`.

Een instelling die met `occ config:app:set` wordt gewijzigd gaat niet via FormVox: het auditlog van Nextcloud bevat
dan het commando zoals het is getypt, met de waarde erbij. Stel de licentiesleutel daarom in via de
beheerinstellingen.

### Wat wordt gelogd

De regels hierboven in het auditlog zijn alles wat FormVox zelf vastlegt over wat mensen doen. Daarnaast:

- Een formulier is een bestand, dus een formulier maken, wijzigen en verwijderen zijn bestandsacties, die het
  auditlog van Nextcloud zelf vastlegt, zoals bij elk bestand. Een formulier delen is een Nextcloud-share, die het
  ook vastlegt.
- Een fout linkwachtwoord krijgt geen regel; het telt mee voor de brute-force-bescherming van Nextcloud, die verdere
  pogingen vanaf dat adres vertraagt.
- In `nextcloud.log` schrijft FormVox fouten en waarschuwingen, en op debugniveau de geweigerde inzendingen uit
  [Geweigerde inzendingen in het log](#geweigerde-inzendingen-in-het-log).

### Logs bekijken

De regels van FormVox in het auditlog, en de berichten in het Nextcloud-log-bestand:

```bash
grep '/apps/formvox/' /path/to/nextcloud/data/audit.log
tail -f /path/to/nextcloud/data/nextcloud.log | grep formvox
```

## Beveiligings-best-practices

### Voor beheerders

1. **Houd up-to-date** — installeer FormVox-updates direct
2. **Bekijk permissies** — audit formulier-toegang regelmatig
3. **Monitor gebruik** — check op ongebruikelijke activiteit
4. **Schakel HTTPS in** — gebruik altijd versleutelde verbindingen
5. **Sterke wachtwoorden** — handhaaf wachtwoord-beleid
6. **Externe afbeeldingen** — laat *Externe afbeeldingen toestaan* uit, tenzij formulieren afbeeldingen van elders nodig hebben; zie [Configuratie](configuration.nl.md#externe-afbeeldingen)

### Voor formulier-makers

1. **Minimale data** — verzamel alleen wat je nodig hebt
2. **Passende deling** — over-share formulieren niet
3. **Wachtwoord-bescherming** — gebruik voor gevoelige formulieren
4. **Vervaldatums** — stel in voor tijdelijke formulieren
5. **Bekijk antwoorden** — verwijder zodra niet meer nodig

### Voor publieke formulieren

1. **Rate limiting** — laat de rate limiting van Nextcloud aan (de standaard)
2. **Vervaldatum** — stel redelijke termijnen in
3. **Wachtwoorden** — gebruik voor gevoelige content
4. **Anti-spampuzzel** — staat altijd aan voor invullers die niet zijn ingelogd; niets in te stellen

## Incident response

### Vermoeden van data-breach

Als je vermoedt dat er ongeautoriseerde toegang is geweest:

1. **Schakel delen uit** — verwijder publieke links direct
2. **Bekijk logs** — check op verdachte activiteit
3. **Exporteer data** — bewaar een kopie voor onderzoek
4. **Notificeer** — informeer betrokken gebruikers indien vereist
5. **Reset** — wijzig wachtwoorden, bekijk permissies

### Spam/misbruik

Als een formulier wordt misbruikt:

1. **Verlaag de limiet** — stel met `ratelimit_overwrite` een lager aantal per netwerk in voor `formvox.public.submit`
2. **Voeg wachtwoord toe** — vereist authenticatie
3. **Beperk toegang** — limiteer tot bekende gebruikers
4. **Verwijder spam** — verwijder ongewenste antwoorden
5. **Schakel tijdelijk uit** — indien nodig

## Volgende stappen

- Bekijk [Configuratie](configuration.md)-opties
- Check [API-beveiliging](../architecture/api-reference.md)
- Lees [Architectuur-overzicht](../architecture/overview.md)
