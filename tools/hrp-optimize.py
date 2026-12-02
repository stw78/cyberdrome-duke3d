import json,os,io,sys,shutil
from multiprocessing import Pool
from PIL import Image
Image.MAX_IMAGE_PIXELS=None
SRC='/home/user/hrp/x'; DST='/home/user/hrp/web'; MAX=int(os.environ.get('MAXSIDE','1024'))
def work(f):
    s=os.path.join(SRC,f); d=os.path.join(DST,f); os.makedirs(os.path.dirname(d),exist_ok=True)
    orig=os.path.getsize(s)
    if not f.lower().endswith(('.png','.jpg','.jpeg','.tga')):
        shutil.copyfile(s,d); return orig,orig
    try:
        im=Image.open(s); im.load()
    except Exception as e:
        shutil.copyfile(s,d); return orig,orig
    if max(im.size)>MAX and not f.startswith('highpal/'):
        r=MAX/max(im.size); im=im.resize((max(1,round(im.size[0]*r)),max(1,round(im.size[1]*r))),Image.LANCZOS)
    alpha = im.mode in ('RGBA','LA','PA') or (im.mode=='P' and 'transparency' in im.info)
    if alpha:
        a=im.convert('RGBA').getchannel('A')
        if a.getextrema()[0]==255: alpha=False
    buf=io.BytesIO()
    if alpha: im.convert('RGBA').save(buf,'PNG',optimize=True)
    else: im.convert('RGB').save(buf,'JPEG',quality=85,optimize=True)
    data=buf.getvalue()
    if len(data)>=orig and max(Image.open(s).size)<=MAX: shutil.copyfile(s,d); return orig,orig
    open(d,'wb').write(data); return orig,len(data)
if __name__=='__main__':
    keep=json.load(open('/home/user/hrp/keep.json'))
    with Pool(os.cpu_count()) as p: r=p.map(work,keep,chunksize=8)
    print(sum(a for a,b in r)>>20,'MB ->',sum(b for a,b in r)>>20,'MB')
    for f in os.listdir(SRC):
        if f.endswith(('.def','.txt')): shutil.copyfile(os.path.join(SRC,f),os.path.join(DST,f))
    for dp,dn,fn in os.walk(SRC):
        for f in fn:
            if f.endswith('.def'):
                rel=os.path.relpath(os.path.join(dp,f),SRC); os.makedirs(os.path.dirname(os.path.join(DST,rel)) or DST,exist_ok=True); shutil.copyfile(os.path.join(dp,f),os.path.join(DST,rel))
