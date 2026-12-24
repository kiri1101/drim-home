<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>API DrymHome</title>
<meta name="description" content="Cette maison, c’est l’API de DrymHome. Chaque recherche, chaque visite et chaque message passe par sa porte.">
<link rel="icon" href="data:,">
<link rel="preload" href="{{ asset('home/montserrat-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
<style>
@@font-face { font-family: "Montserrat"; font-weight: 400 600; font-display: swap; src: url("{{ asset('home/montserrat-latin.woff2') }}") format("woff2"); }
:root { color-scheme: light; --shell: #FAF7F2; --surface: #FFFFFF; --ink: #1A1A17; --muted: #6B6560; --hairline: #E7E1D8; --control: #8A8279; --action: #C2410C; }
*, *::before, *::after { box-sizing: border-box; min-width: 0; }
body { margin: 0; background: var(--shell); color: var(--ink); font: 400 16px/1.55 "Montserrat", system-ui, "Segoe UI", sans-serif; overflow-x: clip; }
h1, h2, .wordmark { margin: 0; font-weight: 600; line-height: 1.12; letter-spacing: -.02em; text-wrap: balance; }
p { margin: 0; }
.page { max-width: 1440px; margin: 0 auto; padding: 20px 16px 40px; }
.wordmark { font-size: 22px; }
.hero { display: grid; gap: 12px; }
.intro { position: relative; z-index: 1; display: flex; flex-direction: column; align-items: flex-start; gap: 20px; padding-top: 28px; }
h1 { max-width: 9ch; font-size: clamp(40px, 4.9vw, 70px); letter-spacing: -.035em; }
.intro p { max-width: 34ch; color: var(--muted); font-size: 18px; }
.actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 24px; }
.button { display: inline-flex; align-items: center; min-height: 48px; padding: 0 24px; border-radius: 8px; background: var(--action); color: #FFFFFF; font-weight: 600; text-decoration: none; }
.button:hover { background: #9A330A; }
.link { display: inline-flex; align-items: center; min-height: 44px; color: var(--action); font-weight: 600; text-underline-offset: 4px; }
.house { position: relative; aspect-ratio: 10 / 7; margin: 0 -16px; }
.house img, .house canvas { position: absolute; inset: 0; width: 100%; height: 100%; }
.house canvas { opacity: 0; }
.house.is-live canvas { opacity: 1; }
.house.is-live img { visibility: hidden; }
.house figcaption { position: absolute; right: 16px; bottom: 0; left: 16px; color: var(--muted); font-size: 14px; text-align: center; }
.room { display: grid; gap: 24px; }
.room + .room { margin-top: 24px; }
[hidden] { display: none !important; }
.panel { display: grid; gap: 24px; padding: 24px 0 0; border-top: 1px solid var(--hairline); }
.rooms { display: flex; flex-wrap: wrap; gap: 0 22px; margin: 4px 0 20px; }
.rooms button { min-height: 44px; padding: 0; border: 0; border-bottom: 2px solid transparent; background: none; color: var(--muted); font: 600 15px "Montserrat", system-ui, sans-serif; cursor: pointer; }
.rooms button:hover { color: var(--ink); }
.rooms button[aria-pressed="true"] { border-color: var(--action); color: var(--ink); }
.rooms .pause { margin-left: auto; padding: 0 16px; border: 1px solid var(--control); border-radius: 8px; color: var(--ink); }
h2 { font-size: clamp(24px, 2.4vw, 32px); }
.story p { max-width: 44ch; margin-top: 10px; color: var(--muted); font-size: 18px; }
.ops { display: grid; gap: 8px; align-content: start; margin: 0; padding: 0; list-style: none; }
.ops li { display: grid; grid-template-columns: 64px minmax(0, 1fr); align-items: center; gap: 2px 14px; padding: 8px 14px 8px 8px; border: 1px solid var(--hairline); border-radius: 8px; background: var(--surface); }
.verb { grid-row: span 2; align-self: stretch; display: grid; place-items: center; border-radius: 6px; background: #1D4E89; color: #FFFFFF; font-size: 13px; font-weight: 600; }
.verb.POST { background: #3F6B2A; }
.verb.PATCH { background: #8A5A00; }
.ops code { overflow-wrap: anywhere; font: 600 14px/1.4 "Montserrat", system-ui, sans-serif; }
.ops span:last-child { color: var(--muted); font-size: 14px; }
:focus-visible { outline: 2px solid var(--action); outline-offset: 3px; border-radius: 8px; }
@@media (max-width: 767.98px) { .rooms { gap: 0 18px; } }
@@media (min-width: 768px) { .page { padding: 24px 32px 48px; } .room { grid-template-columns: 5fr 7fr; gap: 24px 48px; } .rooms { margin: 0; } .house { margin: 0 -32px; } }
@@media (min-width: 1024px) { .page { padding: 28px 48px 48px; } .hero { grid-template-columns: minmax(0, 4fr) minmax(0, 9fr); align-items: center; } .intro { padding: 0 0 24px; } .house { margin: -24px -48px 0 -56px; } }
</style>
</head>
<body>
<main class="page">
  <span class="wordmark">DrymHome</span>
  <div class="hero">
    <div class="intro">
      <h1>Faites comme chez vous.</h1>
      <p>Cette maison, c’est l’API de DrymHome. Chaque recherche, chaque visite et chaque message passe par sa porte.</p>
      <div class="actions"><a class="button" href="{{ $clientUrl }}">Trouver un logement</a><a class="link" href="#documentation">Lire la documentation</a></div>
    </div>
    <figure class="house" id="house">
      <img src="{{ asset('home/house.webp') }}" width="1400" height="980" alt="Le plan en relief d’une maison de six pièces, sans toit. Un chemin relie un téléphone à la porte d’entrée, puis à chaque pièce. La pièce Annonces est allumée." fetchpriority="high">
      <canvas id="canvas" aria-hidden="true"></canvas>
      <figcaption id="status">&nbsp;</figcaption>
    </figure>
  </div>
  <section class="panel" id="documentation" aria-label="Ce que fait l’API">
    <div class="rooms" id="rooms"></div>
    <div>
      @foreach ($rooms as $room)
        <article class="room" data-room="{{ $room['name'] }}">
          <div class="story">
            <h2>{{ $room['title'] }}</h2>
            <p>{{ $room['text'] }}</p>
            @if ($docsUrl)
              <a class="link" href="{{ $docsUrl }}">Ouvrir la documentation Swagger</a>
            @endif
          </div>
          <ul class="ops">
            @foreach ($room['operations'] as $operation)
              <li><span class="verb {{ $operation['method'] }}">{{ $operation['method'] }}</span><code>/api/v1{{ $operation['path'] }}</code><span>{{ $operation['does'] }}</span></li>
            @endforeach
          </ul>
        </article>
      @endforeach
    </div>
  </section>
</main>
<script type="module" src="{{ asset('home/house.min.js') }}?v={{ $scriptVersion }}"></script>
</body>
</html>
