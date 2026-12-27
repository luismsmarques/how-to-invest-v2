---
name: content-studio
description: Use when one topic has to become a full content package — guide (PT + EN), Instagram/Facebook carousel, short vertical video (Reels/Shorts) and captions — or when the owner says "equipa de conteúdo", "faz o próximo guia", "carrossel", "vídeo", "publica nas redes". Orchestrates the conteudo-* agents and holds the approval gate.
---

# content-studio — one topic, one package

One verified guide feeds everything else. Social pieces summarise the guide; they never carry a claim or number that is not in it.

## The team (`.claude/agents/`)
| Agent | Delivers | Hands over to |
|---|---|---|
| `conteudo-investigador` | Fact sheet: each rule with its official source and date | redator |
| `conteudo-redator` | Guide PT + EN (Markdown), captions | imagem, video |
| `conteudo-imagem` | Carousel 1080×1350, cover | revisor |
| `conteudo-video` | Vertical video 1080×1920 with captions | revisor |
| `conteudo-revisor` | Pass/fail list; never saw the work being made | owner |
| `conteudo-publicador` | Publishes only what was approved | — |

## Order
1. Investigador → 2. redator → 3. imagem and video → 4. revisor → 5. fixes → 6. **owner approves** → 7. publicador.

## Gates
- **Nothing is published without the owner's OK on that exact piece.** An OK for the guide is not an OK for the video.
- No fact without an official source checked this month. When sources disagree, the guide says so.
- The reviewer runs as a separate agent and gets the sources, not the author's reasoning.

## Rules for social
- No broker, company, ticker or affiliate link in any social piece. The only call to action is the guide on howtoinvest.pro.
- Every carousel and video ends with the disclaimer: educational content, not tax or financial advice.
- European Portuguese, "tu", said the way a friend would say it. English version of the guide always.
- Voice: the owner's own cloned voice, for this project only. Never clone anyone else. He chose "My-Voice" (`8907ef18-24a5-43bd-810a-755b174c5f5f`, type `element`) with model `elevenlabs_v4` on Higgsfield, one job per scene.
- Transcribe every take before using it. Known traps: "desce" sounds like "dez" (write "baixa"); the site address is written "how to invest, ponto, pró"; form letters are "gê" and "jota".
- Label the video as made with an AI voice where the platform asks for it.

## Reel style (approved by the owner, 27 Dec 2026)
- **One idea per reel**, 28-35 s. A guide with five ideas makes five reels.
- **One everyday object carries the comparison** and is filmed close up: two cheeses (holding period), honey jars with a pinhole (fees), oranges and juice (losses). Navy background, dark slate, warm side light in every one.
- First frame: movement plus an open question or a number, already readable at second 0. No logo intro.
- New picture every 1.5-4 s, on the word it belongs to. The number sits next to the object it describes.
- **The picture is to scale.** Levels, slices and counts follow the real sums; where the generated picture is off, correct it in a script (`fees-honey/fill.py`, `perdas-laranjas/fill.py`).
- A claim made on screen keeps its condition on screen ("exemplo", holding period, rate).
- Last picture leads back to the first, so the loop has no jump. Close with "guarda isto" / "save this" and the disclaimer.
- Build: `<slug>/overlay.html` + `timeline.js` (text), `edit.py` (cuts, sound), media in `<slug>/media/` (not committed), then `python3 content-studio/montagem.py <slug> stills <seconds...>` before the full render.

## Channels
- **Portuguese** goes to "Como Começar a Investir" (Facebook, Instagram): logo `MARCA_PT`, topics for people living in Portugal.
- **English** goes to How To Invest (Facebook, Instagram @howtoinvest.pro, YouTube @howtoinvest-pro): logo `LOGO`, topics that hold in any country, amounts in $.
- Never cross-post between the two languages.

## Files
- Guide: `wp-content/plugins/hti-engine/content/learn/<slug>.md` + row in `learn-plan.csv`.
- Social source: `content-studio/<slug>/` (HTML for slides and video, script, captions). Rendered PNG/MP4 are not committed.
- Render: `python3 content-studio/render.py <slug> slides|video|all`.

## Guide importer
`wp hti import-learn` **publishes new guides straight away**. Run it only after approval.

## Cadence
One package a week. Skip a week rather than ship something unverified.
