# Cyberdrome Duke Nukem 3D

WordPress-plugin som kör Duke Nukem 3D i webbläsaren, som sida (`[cyberduke]`) och som app på skrivbordet i **Cyberdrome OS**.

## Funktioner

- **Två spelmotorer**, båda kompilerade till WebAssembly med Emscripten (GPL-2.0):
  - **EDuke32** (standard): modern port av originalkoden, klassisk 8-bitarsgrafik i 640×480, 60 bilder/s. Ljud och AdLib-musik via SDL2.
  - **Chocolate Duke3D**: ligger så nära DOS-originalet från 1996 som möjligt.
  - Administratören väljer standardmotor under *Duke Nukem 3D → Inställningar* och kan slå på en egen ikon per motor på skrivbordet i Cyberdrome OS. En sida kan välja med `[cyberduke engine="eduke32"]` eller `engine="chocolate"`.
- **Sharewareversionen** (episod 1, L.A. Meltdown) ingår och kan spelas av alla besökare.
- **Egen fullversion:** inloggade användare laddar upp sin egen `DUKE3D.GRP` (1.3D eller Atomic Edition) i profilen. Filen sparas privat under `uploads/cyberduke/u<ID>/` bakom `.htaccess` och levereras bara till ägaren via REST-API:t (`cyberduke/v1/grp/<id>/duke3d.grp`), precis som WAD-filerna i Cyberdrome Doom.
- **Sparade spel och inställningar** (`game0–9.sav` + `duke3d.cfg` för Chocolate, `save0000–0099.esv` + `eduke32.cfg` + `settings.cfg` för EDuke32) synkas till servern för inloggade användare.
- **Ljud:** ljudeffekter via Web Audio. Musiken (MIDI) spelas med Cyberdrome Doom:s General MIDI-ljudbank om Doom-pluginet är installerat.
- **Cyberdrome OS:** appen syns automatiskt på skrivbordet (rubrikrader i pluginfilen + filtret `cyberdrome_os_apps`) med egen pixelikon. BIOS-inställningen för långsam processor sänker bildfrekvensen även här.

## Shortcode

`[cyberduke grp="shareware" engine="eduke32" lock="1" title="DUKE NUKEM 3D" width="960"]` – alla attribut är valfria.

## Bygga motorerna själv

### EDuke32

Kör `engine/build-eduke32.sh` med Emscripten SDK aktiverat. Skriptet hämtar EDuke32 (https://voidpoint.io/terminx/eduke32), lägger på `engine/eduke32-web.patch` och kopierar `eduke32.js`/`eduke32.wasm` hit.

Webbändringarna i korthet: emcc-stöd i makefilerna, tidtagning med `CLOCK_MONOTONIC` (RAW fryser speltiden i webbläsaren), motorn lämnar tillbaka kontrollen till webbläsaren varje bild (Asyncify), WASD-standard med C för ducka (Ctrl+W stänger fliken) och höger musknapp för spark. Patchen innehåller också början på WebGL-stödet (Polymost via gl4es) som kommer som HD-val senare.

### Chocolate Duke3D

Källkod: https://github.com/fabiensanglard/chocolate_duke3D (commit från 2019-03-08). Lägg på `engine/chocolate-duke3d-web.patch` och kör `engine/build.sh` med Emscripten SDK aktiverat. Resultatet är `out/duke3d-engine.js` och `out/duke3d-engine.wasm`.

Webbändringarna i korthet: tangentbord och mus matas direkt från sidan (`duke_key`, `duke_mouse_*`), ljudet hämtas av sidan (`duke_audio_fill`), MIDI skickas till sidan, och motorn lämnar tillbaka kontrollen till webbläsaren en gång per bild (Asyncify).

## Licenser

- Motorn: GPL-2.0 (`engine/LICENSE-GPL.txt`, `engine/README-3DREALMS-SOURCE.txt`).
- Duke Nukem 3D shareware © 1996 3D Realms. Får spridas utan kostnad från gratis webbplatser enligt `shareware/LICENSE.TXT`. Fullversionens data ingår inte.
