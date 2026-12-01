# Cyberdrome Duke Nukem 3D

WordPress-plugin som kör Duke Nukem 3D i webbläsaren, som sida (`[cyberduke]`) och som app på skrivbordet i **Cyberdrome OS**.

## Funktioner

- **Spelmotor:** Chocolate Duke3D (GPL-2.0), kompilerad till WebAssembly med Emscripten. Mjukvarurendering i 640×480, 60 bilder/s.
- **Sharewareversionen** (episod 1, L.A. Meltdown) ingår och kan spelas av alla besökare.
- **Egen fullversion:** inloggade användare laddar upp sin egen `DUKE3D.GRP` (1.3D eller Atomic Edition) i profilen. Filen sparas privat under `uploads/cyberduke/u<ID>/` bakom `.htaccess` och levereras bara till ägaren via REST-API:t (`cyberduke/v1/grp/<id>/duke3d.grp`), precis som WAD-filerna i Cyberdrome Doom.
- **Sparade spel och inställningar** (`game0–9.sav`, `duke3d.cfg`) synkas till servern för inloggade användare.
- **Ljud:** ljudeffekter via Web Audio. Musiken (MIDI) spelas med Cyberdrome Doom:s General MIDI-ljudbank om Doom-pluginet är installerat.
- **Cyberdrome OS:** appen syns automatiskt på skrivbordet (rubrikrader i pluginfilen + filtret `cyberdrome_os_apps`) med egen pixelikon. BIOS-inställningen för långsam processor sänker bildfrekvensen även här.

## Shortcode

`[cyberduke grp="shareware" lock="1" title="DUKE NUKEM 3D" width="960"]` – alla attribut är valfria.

## Bygga motorn själv

Källkod: https://github.com/fabiensanglard/chocolate_duke3D (commit från 2019-03-08). Lägg på `engine/chocolate-duke3d-web.patch` och kör `engine/build.sh` med Emscripten SDK aktiverat. Resultatet är `out/duke3d-engine.js` och `out/duke3d-engine.wasm`.

Webbändringarna i korthet: tangentbord och mus matas direkt från sidan (`duke_key`, `duke_mouse_*`), ljudet hämtas av sidan (`duke_audio_fill`), MIDI skickas till sidan, och motorn lämnar tillbaka kontrollen till webbläsaren en gång per bild (Asyncify).

## Licenser

- Motorn: GPL-2.0 (`engine/LICENSE-GPL.txt`, `engine/README-3DREALMS-SOURCE.txt`).
- Duke Nukem 3D shareware © 1996 3D Realms. Får spridas utan kostnad från gratis webbplatser enligt `shareware/LICENSE.TXT`. Fullversionens data ingår inte.
