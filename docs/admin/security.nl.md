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

Voor publieke formulieren:

- Maximum aantal inzendingen per minuut
- Per-IP-tracking
- Automatisch blokkeren van snelle inzendingen

### Configuratie

Rate-limits worden per formulier geconfigureerd:

1. Open formulier-instellingen → Beveiliging
2. Stel **Max-inzendingen per minuut** in
3. Default: 10 per minuut

### Geblokkeerde requests

Bij rate-limiting:

- Gebruiker ziet een vriendelijke foutmelding
- Moet wachten voor opnieuw proberen
- Legitieme gebruikers worden zelden geraakt

## Duplicaten voorkomen

### Methodes

Voorkom meerdere inzendingen van dezelfde persoon:

| Methode | Hoe het werkt | Beperkingen |
|---------|---------------|-------------|
| Nextcloud-gebruiker | Eén antwoord per account | Vereist login of een beperking tot bepaalde gebruikers of groepen |
| Browser-id | Willekeurige id in de cookie `formvox_browser` | Een andere browser of een privévenster telt als een andere persoon |
| Netwerk en browser | Adres en User-Agent, als de browser geen id heeft | Mensen achter één adres met dezelfde browserversie tellen als één persoon |

### Anonieme formulieren zonder login

Een formulier dat anoniem verzamelt en één antwoord per persoon toestaat, herkent een herhaling aan een willekeurige id in de cookie `formvox_browser`. FormVox zet die cookie zodra de pagina van zo'n formulier opent: 32 willekeurige hexadecimale tekens, één jaar geldig, `HttpOnly`, en via https `SameSite=None`, zodat een ingesloten formulier hem behoudt als de browser cookies van derden toestaat. De server slaat alleen een sleutel-hash van de id en het formulier op, dus antwoorden op twee formulieren zijn daarmee niet aan elkaar te koppelen.

Zonder cookie, bijvoorbeeld in een ingesloten formulier als de browser cookies van derden blokkeert, herkent FormVox een herhaling aan netwerkadres en browser.

Waarom deze cookie geen toestemming nodig heeft, en wat in je privacyverklaring hoort: zie [De cookie `formvox_browser`](#de-cookie-formvox_browser).

### Configuratie

1. Open het formulier en kies **Delen**
2. Laat onder **Reactie-instellingen** de optie **Meerdere inzendingen toestaan** uit (standaard)
3. Zet **Inloggen vereist om te reageren** aan om per account te tellen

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

### De cookie `formvox_browser`

FormVox slaat deze cookie op zonder om toestemming te vragen. Dat mag alleen omdat de cookie zo beperkt wordt gebruikt.

**De regel.** Informatie opslaan in een browser, of daaruit lezen, vereist toestemming. De uitzondering is opslag die "strikt noodzakelijk" is "om ervoor te zorgen dat de aanbieder van een uitdrukkelijk door de abonnee of gebruiker gevraagde dienst van de informatiemaatschappij deze dienst levert" (artikel 5, lid 3, van [Richtlijn 2002/58/EG](https://eur-lex.europa.eu/legal-content/NL/TXT/?uri=CELEX:02002L0058-20091219)). Nationale wetten zetten dit om, in Duitsland bijvoorbeeld [§ 25 lid 2 nr. 2 TDDDG](https://www.gesetze-im-internet.de/ttdsg/__25.html).

**Waarom de cookie strikt noodzakelijk is:**
- De respondent vraagt om deel te nemen aan een formulier dat één antwoord per persoon toestaat. Een herhaling onderscheiden van een nieuwe persoon hoort bij die dienst.
- Het formulier is anoniem, dus het kan niet vragen wie iemand is. Netwerkadres en browser kunnen mensen achter één adres niet uit elkaar houden, zoals collega's in één kantoor. Een willekeurige id in de browser is het minste dat dat wel kan.
- FormVox zet de cookie alleen waar deze controle hem nodig heeft: bij een formulier dat anoniem verzamelt en geen meerdere inzendingen toestaat. Formulieren die inloggen vereisen, beperkt zijn tot bepaalde gebruikers of groepen, of meerdere inzendingen toestaan, krijgen geen cookie, en daar leest FormVox hem ook niet.
- De cookie bevat alleen een willekeurige id. Er staan geen antwoorden in, niets over de persoon en niets over het apparaat. FormVox gebruikt hem alleen voor deze controle. Hij gaat naar geen derde partij en dient niet voor analyse of reclame.
- De server slaat de id nooit op. Bij elk antwoord bewaart hij een sleutel-hash van de id en het formulier. De id is niet uit de hash terug te halen, en de hash koppelt antwoorden op twee formulieren niet aan elkaar.
- Hij is één jaar geldig, zodat een enquête die maanden loopt een herhaling nog herkent. Eén cookie dient alle formulieren, dus een browser heeft maar één id.
- Nextcloud zet cookies voor zijn hele webroot, dus de browser stuurt deze bij elk verzoek aan de instantie mee. Alleen FormVox leest hem, en alleen bij de formulieren hierboven.

**Grenzen.** Wie de cookie verwijdert, of een andere browser of een privévenster gebruikt, telt als een andere persoon. De controle houdt eerlijke respondenten bij één antwoord. Ze houdt niemand tegen die bewust twee keer wil antwoorden. In Firefox krijgt een frame op een andere site per insluitende site een eigen cookie, zodat iemand één keer via de link en één keer op elke zo'n site kan antwoorden.

**Je privacyverklaring.** Toestemming is niet nodig, maar respondenten moeten wel geïnformeerd worden. De sleutel-hash die bij elk antwoord wordt opgeslagen, is een pseudoniem persoonsgegeven onder de AVG. Noem zelf de rechtsgrond daarvoor, bijvoorbeeld een gerechtvaardigd belang bij één antwoord per persoon (artikel 6, lid 1, onder f, AVG). Je kunt deze tekst aanpassen:

> Als je een formulier opent dat anoniem verzamelt en één antwoord per persoon toestaat, slaan we de cookie `formvox_browser` op in je browser. Die bevat een willekeurige id en is één jaar geldig. Bij je antwoord slaan we een sleutel-hash van deze id en het formulier op, zodat het formulier kan zien of deze browser al eerder heeft geantwoord. De id is niet uit de hash terug te halen, en de hash koppelt je antwoorden op verschillende formulieren niet aan elkaar. Stuurt je browser zo'n cookie niet mee, dan slaan we in plaats daarvan een sleutel-hash van je netwerkadres en browser op. Bij antwoorden op andere anonieme formulieren slaan we een sleutel-hash van je netwerkadres en browser op, of van je account als je inlogt. De cookie is strikt noodzakelijk voor het formulier waaraan je deelneemt, daarom slaan we hem op zonder om toestemming te vragen (artikel 5, lid 3, van Richtlijn 2002/58/EG; in Duitsland § 25 lid 2 nr. 2 TDDDG).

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

### Wat wordt gelogd

FormVox logt beveiligings-relevante events:

- Formulier aanmaken/verwijderen
- Permissie-wijzigingen
- Publieke-link-creatie
- Mislukte authenticatie-pogingen

### Logs bekijken

Check het Nextcloud-log-bestand:

```bash
tail -f /path/to/nextcloud/data/nextcloud.log | grep formvox
```

## Beveiligings-best-practices

### Voor beheerders

1. **Houd up-to-date** — installeer FormVox-updates direct
2. **Bekijk permissies** — audit formulier-toegang regelmatig
3. **Monitor gebruik** — check op ongebruikelijke activiteit
4. **Schakel HTTPS in** — gebruik altijd versleutelde verbindingen
5. **Sterke wachtwoorden** — handhaaf wachtwoord-beleid

### Voor formulier-makers

1. **Minimale data** — verzamel alleen wat je nodig hebt
2. **Passende deling** — over-share formulieren niet
3. **Wachtwoord-bescherming** — gebruik voor gevoelige formulieren
4. **Vervaldatums** — stel in voor tijdelijke formulieren
5. **Bekijk antwoorden** — verwijder zodra niet meer nodig

### Voor publieke formulieren

1. **Rate limiting** — altijd inschakelen
2. **Vervaldatum** — stel redelijke termijnen in
3. **Wachtwoorden** — gebruik voor gevoelige content
4. **CAPTCHA** — overweeg voor formulieren met veel verkeer (indien beschikbaar)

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

1. **Schakel rate-limiting in** — verminder inzendingen per minuut
2. **Voeg wachtwoord toe** — vereist authenticatie
3. **Beperk toegang** — limiteer tot bekende gebruikers
4. **Verwijder spam** — verwijder ongewenste antwoorden
5. **Schakel tijdelijk uit** — indien nodig

## Volgende stappen

- Bekijk [Configuratie](configuration.md)-opties
- Check [API-beveiliging](../architecture/api-reference.md)
- Lees [Architectuur-overzicht](../architecture/overview.md)
