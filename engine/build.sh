#!/bin/bash
set -e
cd "$(dirname "$0")"
mkdir -p obj
CF="-O2 -fcommon -DPLATFORM_UNIX -fno-strict-aliasing -w -Wno-error=int-conversion -Wno-error=incompatible-pointer-types -Wno-error=implicit-function-declaration -Wno-error=implicit-int -Wno-error=return-type -Wno-error=incompatible-function-pointer-types -IEngine/src -IGame/src -sUSE_SDL=1"
SRCS="$(ls Engine/src/{cache,display,draw,dummy_multi,engine,filesystem,fixedPoint_math,mmulti,network,tiles}.c) $(ls Game/src/{actors,animlib,config,console,control,cvar_defs,cvars,dummy_audiolib,game,gamedef,global,keyboard,menues,player,rts,scriplib,sector,sounds}.c) $(ls Game/src/audiolib/{fx_man,dsl,ll_man,multivoc,mv_mix,mvreverb,nodpmi,pitch,user,usrhooks}.c) Game/src/midi/sdl_midi.c"
OBJS=""
for s in $SRCS; do o=obj/$(echo $s | tr / _).o; OBJS="$OBJS $o"; if [ ! -f $o -o $s -nt $o ]; then echo CC $s; emcc $CF -c $s -o $o || exit 1; fi; done
o=obj/premap.o; emcc ${CF/-O2/-O0} -c Game/src/premap.c -o $o; OBJS="$OBJS $o"
echo OBJS ok
mkdir -p out
emar rcs obj/libGame.a $(ls obj/Game_src_*.c.o | grep -v audiolib | grep -v midi) obj/premap.o
emar rcs obj/libaudio.a obj/Game_src_audiolib_*.o
emar rcs obj/libmidi.a obj/Game_src_midi_*.o
emar rcs obj/libEngine.a obj/Engine_src_*.o
emcc ${LDOPT:--O2} $LDEXTRA obj/libGame.a obj/libaudio.a obj/libmidi.a obj/libEngine.a -o out/duke3d-engine.js -sUSE_SDL=1 -sASYNCIFY -sASYNCIFY_STACK_SIZE=1048576 -sSTACK_SIZE=1048576 \
  -sMODULARIZE=1 -sEXPORT_NAME=CyberDukeEngine -sALLOW_MEMORY_GROWTH=1 -sINITIAL_MEMORY=67108864 \
  -sINVOKE_RUN=0 -sEXIT_RUNTIME=1 -sENVIRONMENT=web -sFORCE_FILESYSTEM=1 \
  -sEXPORTED_RUNTIME_METHODS=FS,callMain,HEAPU8,HEAP16 -sEXPORTED_FUNCTIONS=_main,_malloc,_free \
  -sDEFAULT_LIBRARY_FUNCS_TO_INCLUDE='$autoResumeAudioContext' 
ls -la out
