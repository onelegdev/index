# Testgranskning

Granskning av `tests/` på grenen `tests` (`6dc180a`), 20 december 2026. Testerna är jämförda med PLAN.md och review.md. Sviten följer review.md väl: nästan varje åtgärdad punkt har ett test som är namngivet efter beteendet. Det som saknas gäller främst `viewIndex`-gaten utanför sidorna. Det som är onödigt är rester från skelettet och tester av beroenden i stället för av paketet.

## Saknas

1. ✅ ~~🟠 **Gaten i sitemapen och den kanoniska URL:en är otestad.** `SitemapController` hoppar över versioner som `viewIndex` nekar och svarar `403` för ett oversionerat projekt. `PageController::canonical()` pekar bara på latest om läsaren får se latest. Planen (§11) och review 3.6–3.7 bygger på att sitemaps "depend on the reader", men inget test definierar en gate och hämtar `sitemap.xml`. ETag-testet täcker bara `llms.txt`.~~
   *Åtgärdat.* Fyndet stämde. Koden gjorde redan rätt, så bara tester behövdes. `AgentOutputsTest` har nu tre fall. En nekad förhandsversion saknas i sitemapen. När latest är nekad listas en äldre versions sidor under sina egna URL:er, och samma sida får sin egen kanoniska URL i taggen och i `Link`-huvudet, så sitemapen och sidan stämmer överens. Ett nekat oversionerat projekt ger `403`. Alla tre fallerar när gate-kontrollerna tas bort ur `SitemapController` och `canonical()`.

2. ✅ ~~🟠 **Uppdateringar av live Livewire-exempel frågar aldrig `viewIndex`.** Det gäller både koden och testerna. Review 1.6 lade till gaten i Playground med motiveringen att en signerad snapshot fortsätter att fungera efter utloggning, och sökningen gör likadant. `ExampleResolver::registerLive()` registrerar däremot exemplets namnrymd utan att fråga gaten, så en räknare i en skyddad förhandsversion fortsätter att svara. Risken är lika liten som i 1.6, men det är samma lucka.~~
   *Åtgärdat.* Fyndet stämde, och gaten ska gälla. Planen (§9) gör `viewIndex` till spärren för privata dokument och förhandsversioner, och motiveringen i 1.6 gäller ordagrant här. `registerLive()` frågar nu gaten för den version som körs live. En nekad version registreras inte. En uppdatering som bär en av dess komponenter får `403` i stället för Livewires "component not found", på samma sätt som Playground svarar. Kontrollen jämför med den exakta namnrymden, inte med prefixet som väljer projekt, så ett nekat projekt vars handle ett annat börjar med blockerar inte det andra. `LiveCodeTest` har två nya fall: en uppdatering som går igenom tills gaten börjar neka, och ett nekat projekt som hoppas över när uppdateringen inte bär någon av dess komponenter. Båda fallerar när gate-kontrollen tas bort.

3. ✅ ~~🟢 **Paketets egen sorteringsnyckel testas inte direkt.** `VersionOrderingTest` har en egen kopia av logiken (`sortKey()` med `str_contains($label, 'x')`) och testar den mot composer/semver. `Version::sortKey()` gör något annat: den matchar `/\.[x*]$/i`, så den hanterar `2.*` och `2.X`, som kopian behandlar fel. En ändring i `Version` fångas bara indirekt, genom ordningen i `VersionSetTest`.~~
   *Åtgärdat.* Fyndet stämde. Kopian kastar för `2.X` och `2.*`, eftersom `normalize()` avvisar dem, medan `Version` ger samma nyckel som för `2.x`. Planen (§8) lovar att etiketter är vad författaren skriver och att stabiliteten sparas skild från nyckeln, så det är `Version` som ska testas. `VersionSetTest` har nu ett dataset som går via `Version::fromLabel()` och kontrollerar nyckel, stabilitet, `isBranch()` och `isPreRelease()` för raderna i planens tabell, `2.X`, `2.*` och den rena siffran `2` (review 10.3). Testet fallerar när `Version` får kopians logik. Kopian och `orders the fixture versions newest first`, som byggde på den, är borttagna ur `VersionOrderingTest`. Resten av filen gäller punkt 2 under Onödigt.

4. 🟢 **En bundle med versionsmappar till ett projekt med en version per gren.** Planen (§5) säger att ett sådant projekt avvisar en bundle med versionsmappar, och att det omvända också avvisas. Bara `index:publish` vägrar idag (`PublishCommand.php:62`). Webhooken och `BundleStore` kontrollerar inte om en mottagen bundle har `versions:` i sin `docs.yaml`. En äldre eller handskriven publicering når alltså fram. Det finns inget test åt något håll.
   *Förslag:* undersök vad som händer med en sådan bundle idag. Avvisa den sedan i webhooken med ett test, eller skjut upp hela regeln till D6 och skriv det i planen.

5. 🟢 **`RenderContext` återställs inte när den inre renderingen kastar.** Review 2.6 lovar att kontexten läggs tillbaka "också om den kastar ett fel" (`finally` i `Renderer.php:78`). Testet `keeps the live Blade of a render that a view renders Markdown inside` täcker bara en inre rendering som lyckas.
   *Förslag:* lägg till ett fall där view composern fångar ett fel från en inre rendering, och kontrollera att den yttre sidans live-delar finns kvar.

6. 🟢 **`#[Locked]` på sökningens `project` och `version` testas inte.** Playgrounden har ett test (`locks the project, version and file`). Sökningen frågar gaten vid varje fråga, så det kostar lite om attributet försvinner. Ett test på tre rader i samma stil skulle ändå skydda det review.md beskriver som en styrka.

Utan automatiskt test, och det är rimligt: kapplöpningen i `materialize()` (2.3, testas via ordningen i städningen) och ⌘K-genvägen (8.2, JavaScript som är kontrollerat i webbläsare).

## Onödigt eller dubbelt

1. **`ServiceProviderTest` har rester från skelettet och M0:**
   - `registers Index as a singleton` har fel namn. `Index` har varit `scoped` sedan review 4.1. Testet går igenom eftersom en scoped-instans är densamma inom en request. `LongLivedProcessTest › gives every request its own registry, also through the facade` testar det som faktiskt gäller. Samma sak gäller `resolves the facade to the singleton`. Ta bort båda.
   - `lets the host app override config` testar Laravels `mergeConfigFrom()`, inte paketet. Ta bort.
   - `does not publish migrations` och `no longer ships the placeholder command` kontrollerade städningen i M0. Arch-regeln `Index stores nothing in a database` skyddar redan det som spelar roll. Ta bort.
   - `merges the default config` jämför hela config-arrayen exakt och måste ändras vid varje ny nyckel. `ConfigCheckTest › accepts the default settings…` och testet av exemplen i config-filen (10.4) visar redan att standardvärdena är giltiga. Behåll den bara om de exakta standardvärdena räknas som ett löfte. Annars kan den kontrollera ett par värden som docs nämner, till exempel `max_bundle_size` och `webhook.path`.

2. **`VersionOrderingTest` testar composer/semver och en fixtur, inte paketet.**
   - `ships a fixture with every kind of version label` testar fixturens mappar.
   - `rejects branch lines in normalize()`, `reports branch lines as stable…` och `turns main into a dev branch…` fastställer bibliotekets beteende. De var en spik inför M2 (planen §8, "Checked"). Ett beteende som ändras i semver fångas redan av `VersionSetTest`, eftersom ordningen och avvisningen av `main` går via `Version`.
   - `orders the fixture versions newest first` finns också i `VersionSetTest`, där den går via paketets kod.

   *Förslag:* ta bort filen och flytta sorteringsnycklarna till `Version` (punkt 3 under Saknas).

3. **Konfigurationsfel testas på två ställen.** `PageRoutesTest › rejects unknown source drivers` ger samma fel med samma meddelande som `InvalidProjectTest › raises the config error when the misconfigured project is asked for`. Ta bort den. `PageRoutesTest › needs the url of a git project` är det enda valideringsfallet utanför `ConfigCheckTest`. Flytta det till datasetet där, så kontrolleras också att `index:check` och `index:cache` misslyckas.

4. **Manuell städning som `Pest.php` redan gör.** Sedan `6dc180a` tar `afterEach` i `Pest.php` bort varje mapp från `docsFolder()`. Ungefär 25 anrop till `File::deleteDirectory()` på sådana mappar finns ändå kvar, till exempel `afterEach` i `FingerprintTest`, `PathSourceTest`, `LiveReloadTest` och `PageCacheTest`, och rader sist i testerna i `DeliveryTest` och `PageRoutesTest`. Raderna sist i ett test körs inte ens när testet misslyckas. Ta bort dem. Behåll städningen av mappar som `docsFolder()` inte skapar: git-repot i `PullTest`, `resource_path('views/vendor/index')` i `KitsTest` och `.snapshots` i `CommandsTest`.

## Kontrollerat utan anmärkning

Varje bockad punkt i review.md 1.1–10.5 har minst ett test som gör det punkten beskriver: XSS i `pinned`, omdirigeringar, hemligheter per projekt, storleksgränser, replay, lås och `503`, rate limiters, `PullDocs` mot en riktig kö och ett riktigt git-repo, materialisering, ogiltiga projekt, fallback-routes, cachevägarna (fingerprint, sidor, Markdown, chunks, UTF-8, locale), Octane-scope, events, kö-config, `about`, validering av config, retries och sökdialogens ARIA. Lagren överlappar på några ställen, till exempel numeriska redirects i både `LoaderTest` och `FingerprintTest` och storleksgränsen i både enhets- och feature-testerna. Där är det avsiktligt: enhetstestet kontrollerar formen och feature-testet kontrollerar löftet.

`DocsTest › registers the package docs at /docs inside the Testbench workbench` startar en process och är långsam, men det är det enda testet av klarkriteriet för M1 och bör stå kvar.
