---
status: done
---

# Spec: zzp-urencriterium-tracker

**Status:** proposed  
**Scope:** shillinq  
**Tier:** T2 (fiscal compliance + operations)  
**Depends on:**  
- `bookkeeping-time-tracking`  
- `bookkeeping-ib-aangifte-zzp`  
**Cross-project:**  
- `openconnector` (ICS/CalDAV import)  
- `openregister` (file-storage + SHA-256)  
- `hrmq` (AO-status, meewerkende-partner)  
- `bookkeeping-wbso-administratie` (S&O-uren sync)  

---

## Purpose

This specification defines the requirements for zzp urencriterium tracker in the Shillinq Nextcloud accounting application, establishing the data model, behaviour and acceptance scenarios for this capability.

## Requirements



### Requirement: REQ-URC-000 Initiatie tracker en doel-norm bepaling

The system SHALL satisfy this requirement: REQ-URC-000 Initiatie tracker en doel-norm bepaling.

Bij eerste activatie van de tracker moet het systeem op basis van het ondernemingsprofiel
(rechtsvorm, arbeidsongeschiktheid-status, AOW-leeftijd, eventueel parallel loondienst)
automatisch de juiste doel-norm (1.225 of 800 uren), het grotendeels-criterium en de
bewijslast-vereisten bepalen (art. 3.6 Wet IB 2001).

#### Scenario: Initialisatie reguliere IB-ondernemer

- **GIVEN** nieuwe ondernemer met eenmanszaak, geen arbeidsongeschiktheid, geen parallel loondienst
- **WHEN** tracker wordt geïnitialiseerd voor 2026
- **THEN** moet doel-norm 1.225 worden gezet
- **AND** mag het grotendeels-criterium niet als toepasselijk worden gemarkeerd
- **AND** moet de standaard categorieën-set worden geactiveerd

@e2e exclude covered by tests/Unit/Scenario/ZzpUrencriteriumTrackerScenariosTest.php::testInitialisatieReguliereOndernemerSets1225AndStandardCategories (phpunit)

#### Scenario: Initialisatie met AO

- **GIVEN** nieuwe ondernemer met UWV-vastgestelde AO 80-100%
- **WHEN** initialisatie loopt
- **THEN** moet doel-norm 800 worden gezet
- **AND** moet normGrondslag "art. 3.6 lid 5 Wet IB 2001" tonen
@e2e exclude a norm rule with no screen of its own; proven by tests/Unit/Scenario/ZzpUrencriteriumTrackerScenariosTest.php (testInitialisatieMetAoSets800OnLid5: purposeNorm 800, normBasis 'art. 3.6 lid 5 Wet IB 2001') (phpunit)

### Requirement: REQ-URC-001 Dagelijkse rolling tally

The system SHALL satisfy this requirement: REQ-URC-001 Dagelijkse rolling tally.

Het systeem moet elke dag de cumulatieve urenstand voor het lopende kalenderjaar
automatisch updaten op basis van time-tracking, agenda, en handmatige registraties.

#### Scenario: Tally na dagregistratie

- **GIVEN** ondernemer registreert 8.5 uur op 21 mei 2026
- **WHEN** end-of-day-batch draait om 23:00
- **THEN** moet UrencriteriumYear.lopendeUren met 8.5 worden opgehoogd
- **AND** moet prognose worden herberekend
@e2e exclude covered by tests/Unit/Scenario/ZzpUrencriteriumTrackerScenariosTest.php::testDagregistratieRaisesCurrentHoursAndForecast (phpunit)

#### Scenario: Reistijd-cap toegepast

- **GIVEN** ondernemer registreert 6 uur reistijd op één dag
- **WHEN** tally draait
- **THEN** moet maximaal 4 uur reistijd geteld worden (cap per dag)
- **AND** moet een notitie "Reistijd-cap toegepast: 2 uur niet meegeteld" worden gelogd
@e2e exclude a tally rule with no screen of its own; proven by tests/Unit/Guard/UrenDagregistratieGuardTest.php (testReistijdCapAppliedWithNote: 6 hours count as 4 with the note 'Reistijd-cap toegepast: 2 uur niet meegeteld') (phpunit)

### Requirement: REQ-URC-002 Prognose engine met seizoenscorrectie

The system SHALL satisfy this requirement: REQ-URC-002 Prognose engine met seizoenscorrectie.

Het systeem moet een prognose tot einde kalenderjaar produceren op basis van een
rolling 12-weeks gemiddelde, gecorrigeerd voor seizoenspatronen (zomerdip,
december-dip), bekende vakantieperioden, en ingeplande opdrachten.

#### Scenario: Prognose includeert geplande vakantie

- **GIVEN** ondernemer heeft vakantie ingepland 15 juli — 9 augustus
- **WHEN** prognose wordt berekend
- **THEN** moet die periode op 0 uren staan
- **AND** moet kansBehaaldNorm dienovereenkomstig dalen
@e2e exclude partly covered by tests/Unit/Service/HoursForecastServiceTest.php::testFullMonthVakantieZeroes (phpunit: a vacation over all of August puts August on 0 hours) and tests/Unit/Service/UrenPrognoseHolidayMonthsTest.php::testHolidayMonths (phpunit: a range that starts or ends inside a month is read as a partial month). tests/Unit/Service/UrenPrognosePlannedHolidayTest.php::testPlannedHolidayLowersForecastAndChanceOfNorm (phpunit) runs this scenario's own range, 15 July to 9 August: July and August are halved, September is untouched, the year falls under 1225 hours and kansBehaaldNorm drops with it. That a partial month is cut down to the exact days that remain, rather than halved, is not built, so it is not asserted.

#### Scenario: Prognose past seizoenscorrectie toe

- **GIVEN** historische data toont 25 procent lagere uren in augustus
- **WHEN** augustus-prognose wordt berekend
- **THEN** moet augustus 25 procent onder rolling-gemiddelde liggen
- **AND** moet het model versienummer "v3.2-12wk-seasonal" tonen
@e2e exclude a forecast rule with no screen of its own; proven by tests/Unit/Scenario/ZzpUrencriteriumTrackerScenariosTest.php (testAugustPrognoseIs25PercentUnderAverage: August is 0.75 of the neutral month, modelVersion v3.2-12wk-seasonal) (phpunit)

### Requirement: REQ-URC-003 Drempel-alerts op kritieke momenten

The system SHALL satisfy this requirement: REQ-URC-003 Drempel-alerts op kritieke momenten.

Het systeem moet alerts genereren op vaste momenten (kwartaal-eind) en bij
prognose-omslagen (OP_KOERS → RISICO of RISICO → KRITIEK), met concrete
handelingsperspectieven.

#### Scenario: Q3-alert bij prognose-tekort

- **GIVEN** per 30 september lopende uren 916, prognose 1180
- **WHEN** Q3-end-batch draait
- **THEN** moet een alert van het type `FORECAST_RISK_DROP` worden gegenereerd, naast de informatieve `QUARTER_END`-alert
- **AND** moet handelingsperspectief minimaal 3 concrete acties bevatten
@e2e exclude partly covered by tests/Unit/Service/UrenAlertServiceTest.php::testQ3EndWithForecastShortfallRaisesAlertWithActions (phpunit: 30 September is a quarter end, and 916 hours with a 1180 forecast build a `QUARTER_END` alert with its deficit and at least three actions). The alert type is `QUARTER_END`, not the `PROGNOSE_RISICO_DROP` of this scenario, and the batch that runs at quarter end is not driven.

@e2e exclude a quarter-end batch rule with no screen of its own; proven by tests/Unit/Service/HoursAlertServiceTest.php (testQuarterBatchRaisesForecastRiskDropWhenUnderNorm), tests/Unit/Service/HoursQuarterAlertRunTest.php (testAQuarterEndUnderTheNormSavesBothAlertsOnce: the daily job's run saves both alerts on 30 September and no duplicates on a second run; testAQuarterEndAtTheNormSavesOnlyTheQuarterEndAlert; testADayThatIsNotAQuarterEndSavesNothing) and tests/Unit/BackgroundJob/HoursQuarterAlertJobTest.php (phpunit)

#### Scenario: Omslagalert bij ziekte

- **GIVEN** ondernemer registreert 2 weken ziekte (eerder bij OP_KOERS)
- **WHEN** prognose wordt herberekend
- **THEN** moet bij omslag naar RISICO direct een alert worden gegenereerd
- **AND** moet de alert verwijzen naar de ziekteperiode als oorzaak
@e2e exclude partly covered by tests/Unit/Service/UrenAlertServiceTest.php::testOmslagToKritiek (phpunit: a switch to a higher severity builds an alert of urgency `CRITICAL` whose cause names the old and the new status and which carries at least three actions). That the cause names the sick period, and the switch to RISICO that the scenario describes, are not asserted.

A sick day is a day registration with category `SICK`: it adds no hours, and saving it recalculates the forecast of its year.

@e2e exclude an alert rule with no screen of its own; proven by tests/Unit/Service/HoursAlertServiceTest.php (testSwitchAlertNamesTheSickPeriod), tests/Unit/Service/HoursForecastRecalculationTest.php and tests/Unit/Listener/SickDayForecastListenerTest.php (phpunit)

### Requirement: REQ-URC-004 Categorisatie en wegingsregels

The system SHALL satisfy this requirement: REQ-URC-004 Categorisatie en wegingsregels.

Het systeem moet ondersteuning bieden voor alle door de Belastingdienst erkende
uren-categorieën, met de juiste cap-regels en bewijsvereisten per categorie.

#### Scenario: Acquisitietijd zonder cap

- **GIVEN** ondernemer registreert 3 uur acquisitie (telefoneren, offertes)
- **WHEN** categorisatie wordt toegepast
- **THEN** moet alles meegeteld worden (geen cap)
- **AND** moet de fiscale grondslag-referentie "HR 22 mei 1996, BNB 1996/302" beschikbaar zijn

@e2e exclude covered by tests/Unit/Scenario/ZzpUrencriteriumTrackerScenariosTest.php::testAcquisitietijdCountsFullyWithGrondslag (phpunit)

#### Scenario: Scholing met bewijsvereiste

- **GIVEN** ondernemer registreert 8 uur scholing op één dag
- **WHEN** tally draait
- **THEN** moet het systeem vragen om bewijs (factuur cursus, diploma)
- **AND** mag de tally pas definitief gemaakt worden na evidence-upload

@e2e exclude covered by tests/Unit/Scenario/ZzpUrencriteriumTrackerScenariosTest.php::testScholingIsOnlyFinalWithEvidence (phpunit)

### Requirement: REQ-URC-005 WBSO-uren dubbeltelling

The system SHALL satisfy this requirement: REQ-URC-005 WBSO-uren dubbeltelling.

S&O-uren die geregistreerd zijn voor de WBSO-aftrek moeten automatisch meetellen
in het urencriterium, zonder dat ze tweemaal handmatig moeten worden geregistreerd.

#### Scenario: WBSO-S&O-uren tellen mee

- **GIVEN** ondernemer heeft 320 S&O-uren voor 2026 geregistreerd in WBSO-administratie
- **WHEN** urencriterium-tally draait
- **THEN** moeten die 320 uur automatisch meetellen in de BILLABLE_KLANTWERK + R_AND_D categorie
- **AND** mag geen dubbele telling plaatsvinden met time-tracking
@e2e exclude not built: only the category R_AND_D_WBSO exists (register.d/20-zzp-urencriterium-tracker.json, its code list pinned by tests/Unit/Scenario/ZzpUrencriteriumTrackerScenariosTest.php::testInitialisatieReguliereOndernemerSets1225AndStandardCategories); nothing reads the WBSO administration into the tally, so there is no behaviour to test or screen to drive yet (story shillinq#4734)

@e2e exclude a tally calculation with no screen of its own; proven by tests/Unit/Service/HoursCriterionAdjustmentsTest.php (phpunit)

### Requirement: REQ-URC-006 Verlaagd urencriterium bij arbeidsongeschiktheid

The system SHALL satisfy this requirement: REQ-URC-006 Verlaagd urencriterium bij arbeidsongeschiktheid.

Voor ondernemers met UWV-vastgestelde arbeidsongeschiktheid moet het systeem het
verlaagde criterium van 800 uren ondersteunen (art. 3.6 lid 5 Wet IB).

#### Scenario: 800-uren-norm bij WIA

- **GIVEN** ondernemer heeft WIA-uitkering en heeft "AO" geconfigureerd
- **WHEN** UrencriteriumYear wordt aangemaakt voor 2026
- **THEN** moet doelNorm 800 zijn
- **AND** moet normGrondslag "art. 3.6 lid 5 Wet IB 2001" tonen
@e2e exclude a norm rule with no screen of its own; proven by tests/Unit/Scenario/ZzpUrencriteriumTrackerScenariosTest.php (testWiaYearIsCreatedWith800Norm: the 2026 year has purposeNorm 800 and normBasis 'art. 3.6 lid 5 Wet IB 2001', and the year guard accepts it) (phpunit)

### Requirement: REQ-URC-007 Grotendeels-criterium voor combinatie loondienst+ZZP

The system SHALL satisfy this requirement: REQ-URC-007 Grotendeels-criterium voor combinatie loondienst+ZZP.

Voor ondernemers die naast hun zaak in loondienst werken, moet het systeem automatisch
toetsen of meer dan 50 procent van de totale arbeidstijd aan de onderneming wordt
besteed (art. 3.6 lid 2 Wet IB).

#### Scenario: Loondienst > onderneming

- **GIVEN** ondernemer werkt 32 uur per week in loondienst (1670 uur/jaar)
- **AND** registreert 1240 ondernemingsuren
- **WHEN** grotendeelscriterium wordt getoetst
- **THEN** moet "NIET_GROTENDEELS_ONDERNEMING" worden gemarkeerd
- **AND** moet zelfstandigenaftrek geblokkeerd worden ondanks 1225+ ondernemingsuren
@e2e exclude a criterion check with no screen of its own; proven by tests/Unit/Scenario/ZzpUrencriteriumTrackerScenariosTest.php (testLoondienstMajorityBlocksAftrekDespite1225Hours: 1670 employment against 1240 enterprise hours marks NON_LARGELY_ENTERPRISE, the stored value of NIET_GROTENDEELS_ONDERNEMING, and blocks the zelfstandigenaftrek) (phpunit)

### Requirement: REQ-URC-008 Zwangerschap fictie 16 weken

The system SHALL satisfy this requirement: REQ-URC-008 Zwangerschap fictie 16 weken.

Het systeem moet de wettelijke fictie ondersteunen dat een ondernemende moeder
geacht wordt te hebben doorgewerkt tijdens 16 weken zwangerschapsverlof (Wet ZEZ).

#### Scenario: Zwangerschapsverlof urentoekenning

- **GIVEN** ondernemer heeft zwangerschapsverlof geregistreerd 1 mei — 21 augustus 2026
- **AND** ondernemer kreeg ZEZ-uitkering (Zelfstandig en Zwanger)
- **WHEN** urencriterium-tally draait
- **THEN** moeten 16 weken * gemiddeld weekuren (op basis voorgaand jaar) worden toegevoegd als "FICTIE_ZEZ"
@e2e exclude not built: only the category FICTION_ZEZ exists (pinned by tests/Unit/Scenario/ZzpUrencriteriumTrackerScenariosTest.php::testInitialisatieReguliereOndernemerSets1225AndStandardCategories); no code adds the 16 weeks of average hours, so there is no behaviour to test or screen to drive yet (story shillinq#4734)

@e2e exclude a tally calculation with no screen of its own; proven by tests/Unit/Service/HoursCriterionAdjustmentsTest.php (phpunit)

### Requirement: REQ-URC-009 Agenda-import met categorie-AI

The system SHALL satisfy this requirement: REQ-URC-009 Agenda-import met categorie-AI.

Het systeem moet een ICS- of Outlook-import bieden waarin agendablokken automatisch
worden gecategoriseerd via een lokale classifier (LLM optioneel, MVP: manual confirm).

#### Scenario: ICS-import categoriseert meetings

- **GIVEN** ondernemer importeert zijn Google Calendar voor mei 2026
- **WHEN** categorie-classifier draait
- **THEN** moeten "Klantmeeting Acme" → KLANTWERK, "Acquisitiegesprek prospect" → ACQUISITIE, "Cursus PHP" → SCHOLING worden gemarkeerd
- **AND** moet de gebruiker per item kunnen heroverwegen voordat het definitief in tally landt

@e2e exclude not built: searched lib/ and src/ on 27 Dec 2026 and found no code for it, so the scenario waits for a story that builds it (the seven categories it would classify into are seeded, see testSevenCategoriesSeededWithGrondslag in tests/Unit/Service/ZzpUrencriteriumTrackerFragmentTest.php)

### Requirement: REQ-URC-010 Audit-vast bewijsdossier

The system SHALL satisfy this requirement: REQ-URC-010 Audit-vast bewijsdossier.

Per kwartaal moet het systeem een PDF-A3-bewijsdossier kunnen genereren dat een
Belastingdienstcontrole doorstaat, met SHA-256-hash en bewaartermijn 7 jaar
(art. 52 AWR).

#### Scenario: Q1-bewijsdossier export

- **GIVEN** Q1 2026 is afgerond
- **WHEN** "Bewijsdossier exporteren" wordt geklikt
- **THEN** moet een PDF worden gegenereerd met dagregistraties, categorisering, bron-referenties
- **AND** moet de SHA-256-hash worden opgeslagen
- **AND** moet het document terugvindbaar zijn via bewaartermijn-index

@e2e exclude partly covered by tests/Unit/Service/ZzpUrencriteriumTrackerFragmentTest.php::testAnEvidenceDossierKeepsItsHashFormatAndRetentionTerm (phpunit): the evidence record holds the hash, file, format and retention term; nothing generates the PDF or stores the hash yet (UrenEvidence is only declared in the register)

#### Scenario: Bewijsdossier bij controle Belastingdienst

- **GIVEN** de Belastingdienst vraagt bewijs urencriterium 2024
- **WHEN** gebruiker zoekt op "evidence 2024"
- **THEN** moet het systeem het bewijsdossier vinden en de SHA-256-hash valideren tegen de oorspronkelijke export

@e2e exclude partly covered by tests/Unit/Service/ZzpUrencriteriumTrackerFragmentTest.php::testAnEvidenceDossierKeepsItsHashFormatAndRetentionTerm (phpunit): the record keeps the hash a control would validate against; the search and the validation are not built

### Requirement: REQ-URC-011 Integratie met IB-aangifte

The system SHALL satisfy this requirement: REQ-URC-011 Integratie met IB-aangifte.

Bij start van IB-aangifte moet het urencriterium-resultaat met evidenceRef
worden doorgestuurd naar `bookkeeping-ib-aangifte-zzp`.

#### Scenario: Urencriterium-bewijs naar IB-aangifte

- **GIVEN** urencriterium 2025 staat op 1462 (BEHAALD)
- **WHEN** IB-aangifte 2025 wordt gestart
- **THEN** moet IB-aangifte het criterium-bewijs ophalen via API
- **AND** moet zelfstandigenaftrek automatisch worden toegekend

@e2e exclude partly covered by tests/Unit/Service/ZzpUrencriteriumTrackerFragmentTest.php::testTheIbAangifteDeductionPointsAtTheTrackerEvidence (phpunit): the deduction record carries the evidence reference, the permitted flag and the 1225 threshold; fetching the tracker's figure through an API and granting the deduction automatically are not asserted

### Requirement: REQ-URC-012 Meerderejaarsoverzicht voor ZZP-strategie

The system SHALL satisfy this requirement: REQ-URC-012 Meerderejaarsoverzicht voor ZZP-strategie.

Het systeem moet een meerderejaars-overzicht (5 jaar terug) bieden zodat
ondernemers patronen herkennen en hun ZZP-strategie kunnen bijsturen.

#### Scenario: 5-jaars trend dashboard

- **GIVEN** ondernemer is sinds 2021 actief
- **WHEN** "Trend uren" wordt geopend
- **THEN** moet een grafiek 2021-2026 verschijnen met gerealiseerde uren per jaar
- **AND** moeten jaren waarin urencriterium niet werd behaald, gemarkeerd worden met rode flag

@e2e exclude not built: searched lib/ and src/ on 27 Dec 2026 and found no code for it, so the scenario waits for a story that builds it

### Requirement: REQ-URC-013 Pre-fill bron-suggesties met automatische detectie

The system SHALL satisfy this requirement: REQ-URC-013 Pre-fill bron-suggesties met automatische detectie.

Het systeem moet open kanalen (e-mail signatuur, agenda-events, factuur-uren) actief
scannen op niet-geregistreerde uren-evidence en pre-fill suggesties bieden zodat
ondernemers niet handmatig backfillen.

#### Scenario: Email-evidence suggereert acquisitietijd

- **GIVEN** ondernemer heeft op 18 mei 14 outbound e-mails naar 6 verschillende prospects gestuurd
- **AND** op 18 mei is geen ACQUISITIE-uur geregistreerd
- **WHEN** dagelijkse suggestie-batch draait
- **THEN** moet een suggestie verschijnen "Lijkt op 1-2 uur acquisitietijd 18 mei (14 mails, 6 prospects)"
- **AND** moet de gebruiker met één klik kunnen accepteren of weigeren

@e2e exclude not built: searched lib/ and src/ on 27 Dec 2026 and found no code for it, so the scenario waits for a story that builds it

#### Scenario: Factuur impliceert klantwerk-uren

- **GIVEN** factuur week 22 toont 12 uur klantwerk voor Acme
- **AND** time-tracking toont slechts 8 uur op die opdracht
- **WHEN** reconciliatie-check draait
- **THEN** moet flag verschijnen "Factuur impliceert 4 uur meer dan geregistreerd — controleren"

@e2e exclude not built: searched lib/ and src/ on 27 Dec 2026 and found no code for it, so the scenario waits for a story that builds it

### Requirement: REQ-URC-014 Multi-onderneming consolidatie

The system SHALL satisfy this requirement: REQ-URC-014 Multi-onderneming consolidatie.

Voor ondernemers met meerdere ondernemingsvormen (eenmanszaak + maatschap of VOF)
moet het systeem het urencriterium per onderneming én geconsolideerd kunnen tonen,
conform fiscale regel dat uren-criterium per onderneming geldt.

#### Scenario: Twee ondernemingen, één meegeteld

- **GIVEN** ondernemer heeft eenmanszaak (920 uur) en VOF-aandeel (450 uur)
- **WHEN** urencriterium-toets draait
- **THEN** moet per onderneming worden getoetst — beide individueel onder 1225
- **AND** moet het systeem waarschuwen "Geen onderneming voldoet aan 1225-norm; zelfstandigenaftrek niet toegestaan"
@e2e exclude not built: the tally and the Loondienst check work on one purposeNorm per year, and no code tests several businesses individually or writes this warning, so there is no behaviour to test or screen to drive yet (story shillinq#4734)

@e2e exclude a tally calculation with no screen of its own; proven by tests/Unit/Service/HoursCriterionAdjustmentsTest.php (phpunit)

### Requirement: REQ-URC-015 Real-time tracking via Toggl/Harvest-integratie (Future T3)

The system SHALL satisfy this requirement: REQ-URC-015 Real-time tracking via Toggl/Harvest-integratie (Future T3).

Het systeem moet via OAuth integratie ondersteunen met populaire tijdregistratie-tools
(Toggl, Harvest, Clockify, Pomofocus) zodat real-time time-entries direct in shillinq landen.

#### Scenario: Toggl-integratie sync

- **GIVEN** ondernemer heeft Toggl gekoppeld via OAuth
- **WHEN** nieuwe time-entry "Klant Acme — backend dev — 1h 23m" in Toggl wordt geboekt
- **THEN** moet die binnen 60 seconden via webhook in shillinq UrenRegistratie verschijnen
- **AND** moet automatisch worden gecategoriseerd als BILLABLE_KLANTWERK

@e2e exclude not built: searched lib/ and src/ on 27 Dec 2026 and found no code for it, so the scenario waits for a story that builds it

### Requirement: REQ-URC-016 Audit-modus voor Belastingdienst-controleur

The system SHALL satisfy this requirement: REQ-URC-016 Audit-modus voor Belastingdienst-controleur.

Het systeem moet een tijdelijke read-only "controleur-toegang" kunnen verlenen aan
een Belastingdienst-inspecteur met scoped access tot urenregistratie + bewijsstukken
voor een opgegeven periode, met volledige access-log.

#### Scenario: Read-only inspecteur-token

- **GIVEN** inspecteur vraagt inzage 2024 urenregistratie
- **WHEN** ondernemer een tijdelijk inspecteur-token uitgeeft (geldig 14 dagen, alleen 2024)
- **THEN** moet de inspecteur via een unieke URL alle 2024 registraties + categorisatie + bron-referenties + bewijsdossiers zien
- **AND** moet elke pagina-view in access-log worden vastgelegd

@e2e exclude not built: searched lib/ and src/ on 27 Dec 2026 and found no code for it, so the scenario waits for a story that builds it

#### Scenario: Token-revocatie

- **GIVEN** inspecteur-token is verleend, ondernemer wil herroepen
- **WHEN** "Token revoceren" wordt geklikt
- **THEN** moet de URL onmiddellijk ongeldig worden
- **AND** moet de inspecteur via mail een revocatie-bevestiging ontvangen

@e2e exclude not built: searched lib/ and src/ on 27 Dec 2026 and found no code for it, so the scenario waits for a story that builds it

### Requirement: REQ-URC-017 Backfill met bewijsplafond

The system SHALL satisfy this requirement: REQ-URC-017 Backfill met bewijsplafond.

Indien een ondernemer achteraf uren wil toevoegen (backfill), moet het systeem dit
alleen toestaan voor de afgelopen 7 dagen zonder beperking; daarbuiten alleen met
expliciete reden + bewijs upload.

#### Scenario: Backfill 5 dagen geleden

- **GIVEN** ondernemer wil 16 mei (vandaag is 21 mei) een vergeten uur toevoegen
- **WHEN** registratie wordt opgevoerd
- **THEN** moet het systeem dit zonder extra eisen accepteren
- **AND** moet het label "Backfill T+5 dagen" stilzwijgend worden bijgevoegd

@e2e exclude covered by tests/Unit/Scenario/ZzpUrencriteriumTrackerScenariosTest.php::testBackfillFiveDaysIsAcceptedAndLabelled (phpunit)

#### Scenario: Backfill 6 weken geleden

- **GIVEN** ondernemer wil voor 5 april (T+6 weken) uren toevoegen
- **WHEN** registratie wordt opgevoerd
- **THEN** moet expliciete reden worden gevraagd
- **AND** moet bewijs (e-mail, factuur, agenda-event) verplicht zijn
- **AND** moet de backfill apart worden gelabeld in evidence-dossier zodat een controleur de context ziet

@e2e exclude covered by tests/Unit/Scenario/ZzpUrencriteriumTrackerScenariosTest.php::testBackfillSixWeeksNeedsReasonAndEvidence (phpunit)

---

## Data Model

See `openspec/architecture/adr-000-data-model.md` for `UrencriteriumYear`,
`UrenRegistratie`, `UrenCategorie`, `UrenPrognose`, `UrenAlert`, `UrenEvidence`
register definitions.

## Fiscal References

- **Wet inkomstenbelasting 2001**, art. 3.6 (urencriterium), art. 3.78 (startersaftrek)
- **Hoge Raad** — 2007 (bewijslast), 2003 (reistijd), 1996 (acquisitie, administratie)
- **Rechtbank Gelderland** — 2024 (Excel-backfill onvoldoende)
- **Belastingdienst Handboek Ondernemen 2026** — ch. 5 (Urencriterium)
- **Wet ZEZ (Zelfstandig en Zwanger)** — fictie 16 weken
- **Algemene wet inzake rijksbelastingen**, art. 52 (bewaartermijn 7 jaar)
