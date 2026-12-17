# Kodgranskning

Granskning av `onelegdev/index` på grenen `checks`, 17 december 2026. Den omfattar `src/` (ca 10 600 rader), vyer, config, routes, tester och CI.

**Läge vid granskningen:** PHPStan (nivå 7), Pint och alla 356 Pest-tester går igenom. Arkitekturen är genomtänkt: betrodd och obetrodd rendering hålls isär, webhooks är signerade, Livewire-egenskaper är `#[Locked]` och arch-tester skyddar lagergränserna.

Prioritet: 🔴 hög · 🟠 medel · 🟢 låg. Åtgärdade punkter är bockade och överstrukna: ✅ ~~1.1~~.

## Börja här

- ✅ ~~**1.1** XSS via `pinned`-länkar i `docs.yaml` (säkerhet).~~
- ✅ ~~**2.1** `PullDocs` tappar pushar som kommer under en pågående pull (korrekthet).~~
- ✅ ~~**3.1** `registerExamples()` körs vid varje request i hela värdappen (prestanda).~~
- ✅ ~~**3.2** `PathSource::fingerprint()` går igenom hela katalogträdet vid varje request (prestanda).~~

Alla fyra var små ändringar med stor effekt.

## 1. Säkerhet

- ✅ ~~1.1 🔴 **XSS via `pinned`-länkar.**~~ *Åtgärdat i `00290ef` (#18).* URL:en från `docs.yaml` sparas utan kontroll av schemat ([Loader.php:355](src/Content/Loader.php#L355)) och skrivs direkt i `href` i sidebaren, i både default- och Flux-kitet. För git- och disk-projekt, som är obetrodda, ger `url: "javascript:…"` lagrad XSS.
  *Åtgärd:* tillåt bara `http`, `https` och relativa länkar, och lägg till ett regressionstest.
- ✅ ~~1.2 🟠 **Öppen omdirigering.**~~ *Åtgärdat i `66f1b77`.* `redirects` och `redirect_from` får peka på vilken extern URL som helst ([PageController.php:54](src/Http/Controllers/PageController.php#L54)).
  *Åtgärd:* blockera externa mål för obetrodda projekt, eller begränsa dem till en lista över tillåtna värdar.
- ✅ ~~1.3 🟠 **En enda webhook-hemlighet för alla projekt.**~~ *Åtgärdat i `a99ed09`.* Om ett pakets CI läcker hemligheten kan den användas för att publicera till alla projekt på docs-sajten. Med `trusted: true` på ett disk-projekt kan den dessutom köra PHP och Blade på servern.
  *Åtgärd:* inför hemligheter per projekt och dokumentera tydligt att hemligheten i det fallet ger kodkörning.
- ✅ ~~1.4 🟠 **Ingen gräns för uppackning.**~~ *Åtgärdat i `86ad640`.* `gzdecode()` körs utan maxlängd ([Bundle.php:109](src/Sources/Bundle.php#L109)), vilket öppnar för en gzip-bomb. Hela bundlen hålls också i minnet.
  *Åtgärd:* sätt en maxstorlek som går att konfigurera, både för request-kroppen och för den uppackade datan.
- ✅ ~~1.5 🟢 **Replay.**~~ *Åtgärdat i `e2fc1c9`.* Index egna signaturer kunde spelas upp igen inom fem minuter. Den verkliga risken var att en uppfångad bundle skickades igen efter en nyare och rullade tillbaka versionen. Webhooken sparar nu varje signatur i cachen medan den är giltig och svarar `409` om den kommer igen. Om den första requesten gav 5xx släpps signaturen, så att ett nytt försök med samma request går igenom.
  GitHub-signaturer avdupliceras inte: `X-GitHub-Delivery` ingår inte i signaturen och kan bytas ut fritt, och en uppspelad push köar bara en pull, som hoppar över commits som redan är lagrade.
- ✅ ~~1.6 🟢 **Playground kontrollerar inte `viewIndex` vid uppdateringar.**~~ *Åtgärdat.* Search gör det, men [Playground.php](src/Livewire/Playground.php) gjorde det inte. LiveReload saknade också ett skydd på serversidan som bara tillåter local-miljön.
  Risken var liten: en Livewire-snapshot är signerad, så den måste komma från en sida som läsaren en gång fick se. Men den signeras med appnyckeln och är inte knuten till sessionen, så den kunde fortsätta användas efter utloggning eller när behörigheten drogs in. Playground frågar nu gaten vid varje rendering, precis som sökningen. LiveReload vägrar med 404 utanför `local` och för projekt som inte är path-projekt, samma villkor som sidan använder när den placerar komponenten. Utan skyddet kunde en uppdatering i produktion gå igenom hela katalogträdet (jfr 3.2). Båda har regressionstester.
- ✅ ~~1.7 🟢 **Ingen rate limiting.** Varken sök, `llms-full.txt`, sitemap eller webhook har throttle.~~ *Åtgärdat.* Fyndet stämde bara för de två ändpunkter som värdappen inte når. Sidor, `.md`, `llms.txt`, `llms-full.txt` och sitemap kör projektets `middleware`, så appen kan lägga till `throttle` där som för vilken route som helst. En gräns per IP i paketet skulle dessutom slå mot AI-tjänsternas delade hämtare, och agentutdata är en av paketets poänger. Kostnaden för `llms-full.txt` och sitemap löses med cachning (3.6). Sökningen går via Livewires update-endpoint och webhooken är paketets egen route. De begränsas nu med namngivna rate limiters, som appen kan definiera om med `RateLimiter::for()`:
  - `index-search`: 120 sökningar i minuten per inloggad användare, annars per IP. Den som överskrider gränsen får ett meddelande i stället för resultat, inte ett Livewire-fel.
  - `index-webhook`: 10 nekade requests i minuten per IP (osignerade, felsignerade eller för stora), därefter `429` med `Retry-After`. Signerade requests räknas aldrig, så CI som publicerar många versioner bromsas inte. Gränsen kontrolleras innan kroppen läses och hashas mot varje projekthemlighet.

  Konfigurationssidan dokumenterar båda och visar hur man throttlar övriga routes via projektets `middleware`. Båda har regressionstester.

## 2. Korrekthet och robusthet

- ✅ ~~2.1 🔴 **`PullDocs` implementerar `ShouldBeUnique`** ([PullDocs.php:18](src/Delivery/PullDocs.php#L18)).~~ *Åtgärdat.* En push som kom medan en pull kördes kastades bort, och dokumentationen kunde bli kvar på den äldre committen.
  Jobbet använder nu `ShouldBeUniqueUntilProcessing` med `$uniqueFor` på en timme. Pushar som kommer medan en pull väntar i kön slås fortfarande ihop till en, men en push som kommer när pullen har börjat köar en ny, eftersom den pågående pullen redan kan ha läst den gamla committen.
  Det räckte inte att bara byta interface: två pulls av samma projekt kunde då köra samtidigt, och den äldre kunde skriva sist och rulla tillbaka versionen (jfr 1.5). Pulls av ett projekt turas därför om via `WithoutOverlapping`, med ett lås som släpper om en worker dör. Att vänta på sin tur räknas som ett försök, så jobbet begränsas med `retryUntil` och `$maxExceptions = 3` i stället för `$tries`. Båda delarna har regressionstester mot en riktig databaskö och ett riktigt git-repo.
  `index:pull` från schemaläggaren går fortfarande direkt till `Puller`, utanför jobbets lås. Kör den samtidigt som ett köat jobb för samma ref kan den äldre pullen fortfarande skriva sist, men tiden det kan hända på är kort.
- ✅ ~~2.2 🟠 **Låsets timeout blir en 500:a.** `block(30)` ([BundleStore.php:269](src/Sources/BundleStore.php#L269)) kastar `LockTimeoutException`.~~ *Åtgärdat.* Om två leveranser till samma projekt krockar, till exempel när en CI-matris publicerar flera versioner samtidigt, och den första håller låset i mer än 30 sekunder, svarade webhooken med en ofångad 500:a som dessutom loggades som ett fel.
  Webhooken svarar nu `503` med `Retry-After: 30`. 409 vore fel: den koden betyder redan att signaturen är mottagen (1.5), `index:publish` försöker inte igen vid 409, och webhooken släpper bara signaturen vid 5xx. Med 503 kan samma signerade request skickas igen, och `index:publish` gör det själv (7.5). Låsets tider är konstanter i `BundleStore`. I `index:pull` och `index:publish --disk` kastas undantaget som förut, så kommandot misslyckas med ett fel. Ett köat `PullDocs` räknar det som ett misslyckat försök och körs igen. Regressionstest finns.
- ✅ ~~2.3 🟠 **Kapplöpning i `materialize()`** ([BundleSource.php:87](src/Sources/BundleSource.php#L87)). Parallella requests skriver samma filer och tar bort gamla revisioner som andra workers fortfarande läser.~~ *Åtgärdat.* Fyndet stämde, och det var värre än det lät. Varje request till en levererad live-version anropar `materialize()` när appen bootar. Därför krockar workers i samma ögonblick som en ny revision kommer.
  - En worker kunde läsa en fil som en annan worker just höll på att skriva om, alltså en trunkerad Blade- eller Livewire-fil.
  - Städningen raderade den förra revisionen medan requests som startat före leveransen fortfarande kompilerade från den.
  - Det allvarligaste: en worker på en äldre revision kunde radera en nyare revision som en annan worker höll på att skriva. Den andra workern skrev sedan `.complete` över en halv katalog, och felet satt kvar tills nästa leverans.

  Varje worker skriver nu till en egen `.staging-…`-katalog och byter namn till revisionens katalog. Namnbytet är atomärt, så katalogen saknas antingen helt eller är komplett, och den ändras aldrig efteråt. Vinner en annan worker namnbytet används dess katalog. En katalog utan `.complete`, som finns kvar från före ändringen, flyttas undan och ersätts. Städningen behåller nu den aktuella revisionen och den närmast föregående. Den raderar övergivna staging-kataloger först när de är en timme gamla, och den läser kataloglistan med `scandir`, eftersom Finder hoppar över punktkataloger. Regressionstester finns. Testerna kan inte köra två processer samtidigt, så det är ordningen i städningen och resultatet som testas, inte själva kapplöpningen.
- ✅ ~~2.4 🟠 **Fel config i ett projekt sänker hela appen.** Routes byggs från config när de laddas ([routes/index.php:23](routes/index.php#L23)), så ett ogiltigt projekt gör att alla routes i värdappen kastar fel.~~ *Åtgärdat.* Fyndet stämde, och det var värre än det lät. `Project::fromConfig()` kastar vid till exempel en okänd `driver` eller en `git`-källa utan `url`, och `projects()` anropas både när routes laddas och i `booted()` via `registerExamples()`. Därför misslyckades varje request i värdappen, även med cachade routes. Det gällde också varje artisan-kommando, även `index:check` och `config:clear`, så felet gick inte ens att undersöka med paketets egna verktyg. Fel i innehållet (`docs.yaml`, bundles) var redan isolerade per projekt. Det gällde bara config.
  Att tyst hoppa över projektet, som granskningen föreslog, hade gått emot planens tanke att fel ska synas (§5: en felstavad nyckel ska få `index:check` att misslyckas, inte tyst göra ingenting). Projektets sidor hade bara blivit 404:or. I stället samlar `Index` projekt som inte går att läsa som `InvalidProjectException`, med det prefix och den domän som config anger. `projects()` returnerar bara giltiga projekt, och felet visas där projektet används:
  - Projektets egna URL:er svarar med felet som en 500:a, som rapporteras som vanligt.
  - `Index::project()`, och därmed `Index::url()`, kastar felet.
  - `index:check` och `index:cache` misslyckas på det. Eftersom `optimize` kör `index:cache` stoppas en deploy innan felet når produktion (jfr 7.4).

  Övriga projekt och appens egna routes fungerar som vanligt. En webhook-request till projektet nekas eftersom projektet inte är känt, så det felar stängt. Regressionstester finns. Valideringen av själva config är oförändrad: ogiltiga värden som tolkas generöst, till exempel `middleware` som inte är en lista, ger fortfarande inga fel (7.4).
- ✅ ~~2.5 🟢 **`prefix => ''` utan `domain`.** Paketets routes registreras före appens, så catch-all-routen `{path?}` skuggar då appens egna GET-routes.~~ *Åtgärdat.* Fyndet stämde, och det var bredare än så. Laravel tar den första routen som matchar, och paketets routes läggs till i `boot()`, medan appens läggs till i `booted`. Det gällde därför alla appens routes under ett projekts prefix, inte bara vid roten. Projekten registrerades också i config-ordning, så `docs` före `docs/widgets` skuggade hela det inre projektet. `index:check` antog redan att det längsta prefixet äger en URL.
  Att bara registrera routes sist går inte, eftersom appens routes läses in efter alla providers. Att bara validera hade lämnat felet kvar. Routes för projekt utan `domain` markeras nu som fallback-routes. Laravel provar dem efter alla andra routes, också med cachade routes, så appens egna routes vinner, också de som andra paket registrerar, till exempel Livewires. Appens egen `Route::fallback()` provas efter docs, så ett projekt vid roten svarar fortfarande på URL:er som ingen annan route tar. Projekt med `domain` behåller sin plats före appens routes. Annars skulle en vanlig `Route::get('/')` ta startsidan på docs-domänen, som är den uppsättning dokumentationen rekommenderar. Projekten sorteras så att projekt med domän kommer först och djupare prefix före grundare, och projekt med ogiltig config ingår i samma ordning.
  Planen säger att fel ska synas (§5), därför får appen inte heller dölja docs tyst. `index:check` slår upp varje sidas URL bland routes och misslyckas om en route utanför projektet svarar först. Konfigurationssidan och planen (§9) beskriver ordningen. Regressionstester finns för roten, domänprojekt, nästlade prefix och kontrollen.
- ✅ ~~2.6 🟢 **`Renderer` är en singleton med muterbar `RenderContext`.** En nästlad rendering skriver över fragmenten från den yttre.~~ *Åtgärdat.* Fyndet stämde, men felet är svårare att nå än det låter. Kontexten används bara medan Markdown görs om till HTML. Docs egen Blade, alltså komponenttaggar, exempel och `+live`, körs först efteråt, när fragmenten och nonce redan är kopierade. Ett exempel som själv renderar Markdown störde därför aldrig. Under själva HTML-steget renderas däremot kit-vyer, och där kan appens overrides och view composers köra egen kod. Renderar de Markdown nollställs den yttre renderingens fragment, och dess live-delar blir kvar som tomma platshållare utan att något fel syns.
  Varje rendering sparar nu kontextens tillstånd när den börjar och lägger tillbaka det när den slutar, också om den kastar ett fel. Renderaren är kvar som singleton, eftersom CommonMark-miljöerna byggs en gång och får kontexten när de skapas. Kontexten håller inte heller kvar versionens `ExampleRepository` mellan renderingar längre (jfr 4.1). Regressionstest finns.

## 3. Prestanda

- ✅ ~~3.1 🔴 **`registerExamples()` körs vid varje request i hela värdappen** ([IndexServiceProvider.php:72](src/IndexServiceProvider.php#L72)), även API-anrop. Den löser versioner, läser bundles och kan materialisera filer till disk.~~ *Åtgärdat.* Fyndet stämde, och det gällde också varje artisan-kommando och kö-jobb. Hooken i `booted` gick igenom varje betrott projekt, löste dess versioner (för path-källor med en genomgång av katalogträdet, jfr 3.2) och skrev levererade exempel till disk, även när requesten inte rörde docs.
  Registreringen behövs bara när Livewire ska hitta en exempelkomponent igen i en update-request. En sida, playgrounden, `index:check` och `index:snapshot` registrerar redan sin version själva via `examples()`. Att begränsa till Index egna routes, som granskningen föreslog, hade inte räckt, eftersom update-requesten går till Livewires route. Index lyssnar nu på Livewires `request`-hook, som körs innan någon komponent hydreras, och läser komponentnamnen ur payloaden. Bara projekt vars namnrymd (`index-widgets-…`) ett namn kan höra till registreras. Namnen kommer från snapshots som inte är verifierade än, men de väljer bara vilka projekt som registreras, aldrig vad som körs, och snapshotens checksumma kontrolleras som vanligt. Övriga requests, Livewire-uppdateringar av appens egna komponenter, sökningen och kommandon laddar inga docs. Det fungerar också bättre under Octane, där `booted` bara körs en gång per worker. Regressionstester skickar en riktig update-request till en nybootad app och visar att varken vanliga requests eller andra komponenters uppdateringar registrerar något.
- ✅ ~~3.2 🔴 **`PathSource::fingerprint()` går igenom hela katalogträdet och kör `stat` på varje fil vid varje request** ([PathSource.php:87](src/Sources/PathSource.php#L87)). Versionsmenyn laddar dessutom manifestet för varje version, så det blir N genomgångar per sidvisning.~~ *Åtgärdat.* Fyndet stämde utanför `local`. I local läser `manifest()` alltid om mappen och räknar ingen fingerprint, och live reload behöver genomgången. En sidvisning av ett path-projekt med N versioner gick igenom trädet minst N+1 gånger: sidans manifest, varje post i versionsmenyn och den kanoniska URL:en. Varje sökning gick dessutom igenom versionens träd.
  En flagga som granskningen föreslog hade gjort cachen helt beroende av `index:cache`. Det går emot planen, där `index:cache` bara värmer cachen (M5) och fel inte ska döljas (§5). Docs som ändrats utan att någon kört `optimize` hade visats inaktuella, utan att det märktes. I stället gäller nu två regler, båda via `Index::fingerprint()`:
  - Varje versions mapp läses högst en gång per request. Det sker med Laravels `once()`, som Octane nollställer mellan requests, så en worker inte låser sig vid en gammal fingerprint.
  - `index:cache`, och därmed `optimize`, sparar varje versions fingerprint i cache store tillsammans med mappens sökväg. Efter det läser requests ingen mapp förrän nästa `index:cache` eller `index:clear`, på samma sätt som `config:cache` fungerar. Har ingen fingerprint sparats bevakas mappen som förut. En fingerprint som sparats för en annan sökväg, till exempel en tidigare release vid zero-downtime-deploy, räknas inte. I `local` används aldrig den sparade fingerprinten.

  Avvägningen är att docs som ändras direkt på en server efter `optimize` syns först efter nästa `index:cache`. Kommandosidan och planen (§3) beskriver det. Regressionstester täcker en läsning per request, den sparade fingerprinten fram till `index:cache` och `index:clear`, en ny sökväg och local. Sökningen använder samma fingerprint. Versionerna läses en gång per request sedan 3.4.
- ✅ ~~3.3 🟠 **Sidor från path-källor cachas aldrig** ([Index.php:343](src/Index.php#L343)). Phiki-highlighting körs vid varje request.~~ *Åtgärdat.* Fyndet stämde utanför `local`. Bara sidor från levererade källor cachades, så varje sidvisning av ett path-projekt körde CommonMark och Phiki på nytt. Planen (§3) lovade redan att renderade sidor cachas i produktion.
  Sidor från path-källor cachas nu på samma sätt som levererade sidor, med versionens fingerprint från 3.2 som nyckel. Mappen läses alltså högst en gång per request, och inte alls efter `index:cache`. Det gäller med samma undantag som förut:
  - Sidor där Blade körde, till exempel med live-exempel, renderas vid varje request.
  - I `local` cachas ingenting, som planen säger.

  Nyckeln innehåller också mappens sökväg, så en release som deployas till en egen katalog renderar sidorna på nytt.
  En sida beror också på appens vyer, kit och config, inte bara på docs-filerna. En deploy som bara ändrar en override hade annars visat gammal HTML i upp till en vecka. Därför startar `index:cache`, och därmed `optimize`, en ny sidgeneration, som `index:clear` redan gjorde. Det gäller även levererade sidor, som hade samma lucka.
  Ett befintligt test avslöjade ett hål till: `index:snapshot` skriver `.snapshots/` i versionens mapp men glömde inga cachar. Sidor och en sparad fingerprint visade därför de gamla förhandsvisningarna. Kommandot glömmer nu versionens cachar, som webhooken gör efter en leverans.
  Kommandosidan och planen (§3, §12) beskriver det. Regressionstester täcker en rendering per ändring, `index:cache`, sidor där Blade körde och local.
- ✅ ~~3.4 🟠 **`projects()` och `versions()` byggs om vid varje anrop**, många gånger per request.~~ *Åtgärdat.* Fyndet stämde för `versions()`, men knappt för `projects()`. En sidvisning av ett versionerat path-projekt anropade `versions()` 16 gånger. Varje anrop körde `glob` på docs-mappen, och om versionerna deklarerades i `docs.yaml` lästes och tolkades filen varje gång. `projects()` byggdes bara tre gånger och läser ingenting från disk, så den lämnas som den är.
  `versions()` läses nu en gång per request och projekt. `once()`, som 3.2 använder, räckte inte: kö-workern nollställer inte `once()` mellan jobb, och `forget()` måste kunna läsa om ett enskilt projekts versioner efter en leverans eller pull, vilket `Once::flush()` inte kan göra utan att tömma allt annat i appen. Minnet följer i stället `BundleStore`, som är bunden `scoped` och som versionerna för levererade projekt redan läses från. Octane och kö-workern glömmer scoped-instanser mellan requests och jobb, så en ny `BundleStore` betyder en ny request. `forget()` glömmer projektets versioner, så webhooken, `index:pull`, `index:snapshot` och `index:clear` ser de nya versionerna i samma request. En `docs.yaml` som inte går att läsa sparas inte, så felet syns vid varje anrop (§5). Regressionstester täcker en läsning per request, en ny request, `forget()` och en trasig `docs.yaml`.
- ✅ ~~3.5 🟠 **`LocalDriver` normaliserar all text vid varje tangenttryckning** ([LocalDriver.php:79](src/Search/LocalDriver.php#L79)), med `Str::ascii` och regex på varje sektion.~~ *Åtgärdat.* Fyndet stämde. Varje sökning, alltså varje tangenttryckning i dialogen, körde `Str::ascii` och regex på titel, rubrik och text i varje sektion av versionen. Mätt på paketets egna docs tog det ungefär 16 µs per kB text, alltså runt 40 ms per tangenttryckning för en sajt i storlek med Laravels docs. Själva jämförelsen mot redan normaliserad text tar en tiondel av det.
  `Section` bär nu titelns, rubrikens och textens normaliserade ord, som räknas ut en gång när `Indexer` bygger versionens index och sparas med det i cache store. Sökningen jämför bara strängar. Det passar planen: indexet byggs i förväg och styrs av versionens fingerprint (3.2), så `index:cache` värmer fortfarande bara cachen och ett ändrat dokument indexeras om vid nästa sökning. Ett index som cachats före ändringen saknar orden och byggs om när det läses, så ingen deploy-åtgärd behövs. Hydreringen kontrollerar nu också typerna i cachedatan i stället för att casta (jfr 6.1). Priset är att varje index tar ungefär dubbelt så mycket plats i cache store. Regressionstester visar att sökningen använder de sparade orden och att ett index utan ord byggs om.
- 3.6 🟠 **`llms-full.txt` och `sitemap.xml` cachas inte.** `llms-full.txt` exporterar alla sidor vid varje anrop.
- 3.7 🟢 **Inga HTTP-cachehuvuden.** Middleware-stacken `web` sätter sessionscookies som stoppar CDN-cachning.
  *Åtgärd:* lägg till `ETag` eller `Cache-Control` baserat på revision eller fingerprint, och erbjud en lättare middleware-stack för publika docs.
- 3.8 🟢 **Hela bundlen ligger i en enda cachepost.** Det krockar med memcacheds gräns på 1 MB.
- 3.9 🟢 **Småsaker:** `hash_file` på CSS:en vid varje sidvisning ([StylesheetController.php:27](src/Http/Controllers/StylesheetController.php#L27)), `glob` i `KitResolver::kits()` vid varje `using()`, och `wire:poll.1s` i LiveReload borde vara `.visible`.

## 4. Laravel Octane och långlivade processer

- 4.1 🟠 **Singletons med tillstånd.** `Index`, `Renderer` och `KitResolver` registreras som singletons ([IndexServiceProvider.php:37](src/IndexServiceProvider.php#L37)) med injicerade `Gate`, `Config` och `Container`, och `$manifests` växer obegränsat. Octane avråder uttryckligen från det.
  *Åtgärd:* gör dem `scoped` eller nollställ dem när en request avslutas, och lägg till ett test som återanvänder appen mellan requests.

## 5. Kodkvalitet och arkitektur

- 5.1 🟠 **`Index` är en gudsklass** (534 rader). Den hanterar register, versioner, manifest-cache, rendering, exempel, URL:er och gate.
  *Åtgärd:* dela upp den, till exempel i `ProjectRepository`, `ManifestCache`, `PageRenderer` och `UrlGenerator`.
- 5.2 🟠 **Service locator och cirkulärt beroende.** `Index` anropar `container->make(Indexer::class)`, och `Indexer` och `LocalDriver` beror i sin tur på `Index`.
- 5.3 🟠 **Duplicerad kod.** Logiken som väljer cache store finns på tre ställen (`Index`, `Indexer`, `BundleStore`). Cachenycklarna är magiska strängar utspridda i koden, och `is_string($project) ? $this->project(...) : $project` upprepas i nästan varje metod i `Index`.
- 5.4 🟢 **Blandad stil.** Ibland används `config()`, `app()` och `redirect()` som helpers, ibland injiceras beroenden. `WebhookController` läser till exempel config via helpern.
- 5.5 🟢 **Breda `catch (Throwable)` som sväljer fel tyst** ([Index.php:449](src/Index.php#L449)).
  *Åtgärd:* anropa åtminstone `report($e)`.
- 5.6 🟢 **Webhook-controllern gör allt.**
  *Åtgärd:* bryt ut signaturkontrollen till en middleware (`VerifyIndexSignature`) och varje event till en egen action-klass.
- 5.7 🟢 **Logik i vyn.** [page.blade.php](resources/views/page.blade.php) har ett `@php`-block som räknar ut flikar och persist-nycklar.
  *Åtgärd:* flytta det till controllern.

## 6. Statisk analys och typer

- 6.1 🟠 **Höj PHPStan från nivå 7 till `max`.** En testkörning på `max` ger bara 33 fel, nästan alla `mixed`-casts från cache- och arraydata (`Manifest::fromArray`, `Indexer`, `RenderedMarkdown`). Med riktig validering vid hydrering försvinner de.
- 6.2 🟢 **Fasaden saknar `@method`-docblocks**, så IDE:er och PHPStan inte känner till metoderna ([Facades/Index.php](src/Facades/Index.php)).

## 7. Laravel- och Livewire-idiom

- 7.1 🟠 **Inga events.** Lägg till till exempel `BundleStored`, `DocsPulled` och `CachesCleared`, så att appar kan haka på, till exempel för att rensa CDN-cachen.
- 7.2 🟢 **Konfiguration för kön.** Låt `PullDocs` köras på en kö och connection som går att konfigurera, och lägg till `$backoff`.
- 7.3 🟢 **Integration med `php artisan about`** via `AboutCommand::add`, som visar projekt, drivrutiner, kit och cache store.
- 7.4 🟢 **Validera config i `index:check`**, inte bara dokumentationen, så att fel syns före deploy.
- ✅ ~~7.5 🟢 **Retries i `PublishCommand`.**~~ *Åtgärdat.* Nätverksfel, 429 och 5xx försöks två gånger till, efter 1 och 5 sekunder. Andra svar ger fel direkt. Eftersom webhooken tar emot varje signatur bara en gång (1.5) signeras varje försök på nytt i en request-middleware. Ett vanligt `Http::retry()` hade skickat samma signatur igen och fått `409` när det första försöket nått servern men klienten tappat svaret. `Signature` läser tiden via `Date::now()`, så att testerna kan styra klockan.

## 8. Tillgänglighet och UX

- 8.1 🟠 **Felaktig ARIA i sökdialogen.** Resultatlistan använder `role="listbox"`, men barnen är länkar utan `role="option"`, `aria-selected` och `aria-activedescendant`. Skärmläsare kan därför inte följa urvalet med tangentbordet.
  *Åtgärd:* använd combobox-mönstret.
- 8.2 🟢 **Global ⌘K/Ctrl+K med `.prevent`** kan krocka med webbläsarens och appens egna genvägar.

## 9. Tester och CI

- 9.1 🟠 **Säkerhetsfynden saknar regressionstester.** Det gäller XSS via `pinned`, omdirigering för obetrodda projekt, storleksgräns för bundles och unikhet för pulls.
  *Åtgärdat:* tester finns nu för `pinned`, omdirigeringar, storleksgränsen och pushar som kommer under en pågående pull (2.1).
- 9.2 🟢 **Ingen kodtäckning i CI.** Lägg till ett jobb med `--coverage --min=…`, och prova `pest --mutate` på `Signature`, `Bundle::assertPath` och `PlaygroundProp::accept`.
- 9.3 🟢 **Produktionens cachevägar testas sparsamt.** Testa `fingerprint`, sidcachen och manifest-cachen utanför `local`.
