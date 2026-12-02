# Makes web512/: every texture larger than 512 px is scaled down so the whole level fits in a
# browser's GPU memory (1024 px textures used ~3.5 GB and crashed the tab).
import os, sys, json, io
from multiprocessing import Pool
from PIL import Image
SRC, DST, MAX = 'web', 'web512', 512
man = json.load(open('parts/manifest.json'))
def one(f):
    s, d = os.path.join(SRC, f), os.path.join(DST, f)
    os.makedirs(os.path.dirname(d), exist_ok=True)
    data = open(s, 'rb').read()
    if f.lower().endswith(('.png', '.jpg', '.jpeg', '.tga')) and not f.startswith(('highpal/', 'highres/screen/')):
        try:
            im = Image.open(io.BytesIO(data))
            if max(im.size) > MAX:
                fmt = im.format
                r = MAX / max(im.size)
                im = im.resize((max(1, round(im.size[0]*r)), max(1, round(im.size[1]*r))), Image.LANCZOS)
                b = io.BytesIO()
                if fmt == 'JPEG': im.convert('RGB').save(b, 'JPEG', quality=88)
                elif fmt == 'TGA': im.save(b, 'TGA')
                else: im.save(b, 'PNG', optimize=True)
                data = b.getvalue()
        except Exception as e:
            print('skip', f, e)
    open(d, 'wb').write(data)
    return f, len(data)
if __name__ == '__main__':
    with Pool(8) as p: res = dict(p.map(one, sorted(man), chunksize=16))
    json.dump(res, open('manifest512.json', 'w'), separators=(',', ':'))
    print(len(res), sum(res.values()) // 2**20, 'MB')
