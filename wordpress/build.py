"""Packs the WordPress plugin into assets/, with the version file that installed copies read to find updates."""
import json, pathlib, re, zipfile

root = pathlib.Path(__file__).resolve().parent
plugin = root / 'videro-woocommerce'
main = (plugin / 'videro-woocommerce.php').read_text(encoding='utf-8')
version = re.search(r'\* Version: (\S+)', main)[1]
assert f"VIDERO_VERSION = '{version}'" in main and f'Stable tag: {version}' in (plugin / 'readme.txt').read_text(encoding='utf-8'), 'versions differ'
with zipfile.ZipFile(root.parent / 'assets/videro-wordpress.zip', 'w', zipfile.ZIP_DEFLATED) as package:
    for file in sorted(plugin.rglob('*')):
        if file.is_file():
            entry = zipfile.ZipInfo(file.relative_to(root).as_posix(), (2026, 1, 1, 0, 0, 0))
            entry.compress_type, entry.external_attr = zipfile.ZIP_DEFLATED, 0o644 << 16
            package.writestr(entry, file.read_bytes().replace(b'\r\n', b'\n'))
(root.parent / 'assets/videro-wordpress.json').write_text(json.dumps(
    {'version': version, 'package': f'https://videro.ir/assets/videro-wordpress.zip?v={version}'}) + '\n', encoding='utf-8', newline='\n')
print('videro-woocommerce', version)
