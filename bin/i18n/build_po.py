#!/usr/bin/env python3
"""Build resources/locales/<locale>/default.po from default.pot and bin/i18n/<locale>.py.

Missing translations are left empty, so the CI check (bin/cake i18n_check) fails
until they are written.
"""
import importlib.util, os, re, sys

locale = sys.argv[1] if len(sys.argv) > 1 else 'fr_CA'
root = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
spec = importlib.util.spec_from_file_location('t', os.path.join(root, 'bin', 'i18n', locale + '.py'))
mod = importlib.util.module_from_spec(spec); spec.loader.exec_module(mod)
pot = open(os.path.join(root, 'resources', 'locales', 'default.pot'), encoding='utf-8').read()

out = ['msgid ""', 'msgstr ""',
       '"Content-Type: text/plain; charset=UTF-8\\n"',
       '"Content-Transfer-Encoding: 8bit\\n"',
       f'"Language: {locale}\\n"',
       '"Plural-Forms: nplurals=2; plural=(n > 1);\\n"', '']
missing = 0
for block in pot.split('\n\n'):
    mid = re.search(r'^msgid "(.*)"$', block, re.M)
    if not mid or not mid.group(1):
        continue
    refs = [l for l in block.splitlines() if l.startswith('#')]
    ctx = re.search(r'^msgctxt "(.*)"$', block, re.M)
    pl = re.search(r'^msgid_plural "(.*)"$', block, re.M)
    key = mid.group(1)
    out += refs
    if ctx:
        out.append(f'msgctxt "{ctx.group(1)}"')
    out.append(f'msgid "{key}"')
    if pl:
        out.append(f'msgid_plural "{pl.group(1)}"')
        forms = mod.P.get(key, ['', ''])
        missing += forms == ['', '']
        for i, f in enumerate(forms):
            out.append(f'msgstr[{i}] "{f.replace(chr(34), chr(92) + chr(34)) if chr(92) + chr(34) not in f else f}"')
    else:
        t = mod.T.get(key, '')
        missing += t == ''
        if '\\"' not in t:
            t = t.replace('"', '\\"')
        out.append(f'msgstr "{t}"')
    out.append('')
path = os.path.join(root, 'resources', 'locales', locale, 'default.po')
os.makedirs(os.path.dirname(path), exist_ok=True)
open(path, 'w', encoding='utf-8').write('\n'.join(out))
print(f'{path}: {missing} missing')
