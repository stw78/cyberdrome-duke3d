import re,os,sys,json
root='/home/user/hrp/x'; sw=set(map(int,open('/home/user/hrp/swtiles.txt').read().split()))
TOK=re.compile(r'"[^"]*"|//[^\n]*|/\*.*?\*/|[{}]|[^\s{}"]+',re.S)
TILEKW={'texture','tile','tile0','tile1','definetexture','tilefromtexture','copytile','dummytile','dummytilerange','setuptile','setuptilerange','animtilerange','tilerange'}
defines={}
stmts=[]  # (files, tiles, defname)
def num(t):
    t=defines.get(t,t)
    try: return int(t,0)
    except: return None
def parse(fn):
    p=os.path.join(root,fn)
    if not os.path.exists(p): print('missing def',fn,file=sys.stderr); return
    toks=[t for t in TOK.findall(open(p,encoding='latin1').read()) if not t.startswith('//') and not t.startswith('/*')]
    depth=0; cur=None; i=0
    while i<len(toks):
        t=toks[i]; tl=t.lower()
        if t=='{': depth+=1
        elif t=='}':
            depth-=1
        elif depth==0 and tl in ('include','#include'):
            parse(toks[i+1].strip('"')); i+=2; continue
        elif depth==0 and tl in ('define','#define'):
            defines[toks[i+1]]=toks[i+2]; i+=3; continue
        elif depth==0 and not t.startswith('"') and num(t) is None:
            cur={'kw':tl,'files':[],'tiles':set(),'def':fn}; stmts.append(cur)
        if cur is not None:
            if t.startswith('"'):
                s=t.strip('"')
                if re.search(r'\.(png|jpg|jpeg|tga|md3|md2|kvx|mhk|ogg|flac|wav|voc|dds|pcx)$',s,re.I): cur['files'].append(s)
            elif tl in TILEKW and i+1<len(toks):
                a=num(toks[i+1])
                if a is not None:
                    if tl in ('dummytilerange','setuptilerange','animtilerange','tilerange') and i+2<len(toks) and num(toks[i+2]) is not None:
                        cur['tiles'].update(range(a,num(toks[i+2])+1))
                    else: cur['tiles'].add(a)
        i+=1
for d in sys.argv[1:] or ['duke3d.def']: parse(d)
keep=set(); drop=set(); notile=0
for s in stmts:
    if not s['files']: continue
    if not s['tiles']: notile+=1; keep.update(s['files'])
    elif s['tiles']&sw: keep.update(s['files'])
    else: drop.update(s['files'])
drop-=keep
def sz(fs): return sum(os.path.getsize(os.path.join(root,f)) for f in fs if os.path.exists(os.path.join(root,f)))
print('stmts',len(stmts),'keep',len(keep),sz(keep)>>20,'MB drop',len(drop),sz(drop)>>20,'MB notile-stmts',notile)
miss=[f for f in keep if not os.path.exists(os.path.join(root,f))]; print('missing',len(miss),miss[:5])
json.dump(sorted(keep),open('/home/user/hrp/keep.json','w'))
import collections; c=collections.Counter(s['kw'] for s in stmts if s['files'] and not s['tiles']); print(c.most_common(10))
