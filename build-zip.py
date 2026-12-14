"""Build dist/related-kit.zip from plugin/related-kit (folder name kept inside the zip).

Entries are sorted and carry a fixed timestamp, so the same sources give the same sha256.
"""
import hashlib, os, zipfile
root = os.path.dirname(os.path.abspath(__file__))
src = os.path.join(root, 'plugin', 'related-kit')
os.makedirs(os.path.join(root, 'dist'), exist_ok=True)
out = os.path.join(root, 'dist', 'related-kit.zip')
files = []
for d, _, names in os.walk(src):
    for n in names:
        full = os.path.join(d, n)
        files.append((full, 'related-kit/' + os.path.relpath(full, src).replace(os.sep, '/')))
files.sort(key=lambda x: x[1])
with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED) as z:
    for full, arc in files:
        info = zipfile.ZipInfo(arc, date_time=(2026, 12, 14, 0, 0, 0))
        info.compress_type = zipfile.ZIP_DEFLATED
        info.external_attr = 0o644 << 16
        with open(full, 'rb') as fh:
            z.writestr(info, fh.read())
print(out, os.path.getsize(out), 'bytes', len(files), 'files')
print('sha256', hashlib.sha256(open(out, 'rb').read()).hexdigest())
for _, arc in files:
    print(' ', arc)
