# Packs the HD files into a few large bundles so a level loads with ~10 requests instead of thousands
# (web hosts block visitors that make thousands of requests). Format: uint32 LE header length,
# JSON header [[path, length], ...], then the files back to back.
import json, os, struct, sys
SRC = 'web'; OUT = 'bundles2'; CHUNK = 8 * 2**20
man = json.load(open('parts/manifest.json'))
lists = json.load(open('maplists.json'))
def write_group(name, files):
    names, cur, size, n = [], [], 0, 0
    def flush():
        nonlocal cur, size, n
        if not cur: return
        hdr = json.dumps([[f, man[f]] for f in cur], separators=(',', ':')).encode()
        fn = '%s-%d.bin' % (name, n); n += 1
        with open(os.path.join(OUT, fn), 'wb') as o:
            o.write(struct.pack('<I', len(hdr))); o.write(hdr)
            for f in cur: o.write(open(os.path.join(SRC, f), 'rb').read())
        names.append(fn); cur, size = [], 0
    for f in files:
        if f not in man: continue
        if size + man[f] > CHUNK and cur: flush()
        cur.append(f); size += man[f]
    flush()
    return names
start = [f for f in sorted(man) if (f.lower().endswith(('.def', '.md3')) or f.startswith('highres/screen/')) and not f.startswith('highpal/')]
start_set = set(start)
lists = {m: [f for f in l if f not in start_set] for m, l in lists.items()}
order = lists['e1l1.map']
common_set = set.intersection(*map(set, lists.values()))
common = [f for f in order if f in common_set]
idx = {'start': write_group('start', start), 'common': write_group('common', common), 'maps': {}}
for m, l in lists.items():
    idx['maps'][m] = write_group(m.replace('.map', ''), [f for f in l if f not in common_set])
json.dump(idx, open(os.path.join(OUT, 'bundles.json'), 'w'), separators=(',', ':'))
print(sum(len(v) for v in [idx['start'], idx['common']]) + sum(len(v) for v in idx['maps'].values()), 'bundles')
print({k: len(v) for k, v in idx['maps'].items()}, len(idx['start']), len(idx['common']))
