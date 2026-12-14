#!/usr/bin/env python3
"""Write the measured release numbers into the upload guide (audit P-01.7/P-01.8).

Usage: update-guide.py <facts.json> <guide.html>

Every element with data-build="KEY" gets its text replaced by facts[KEY], so
no number in the guide is typed by hand. Fails when the plugin bundles a
starter database but the guide (or its reviewer note) still says that no
database is bundled, or when a data-build key is unknown.
"""
import html as htmlmod, json, re, sys

facts = json.load(open(sys.argv[1]))
path = sys.argv[2]
html = open(path, encoding='utf-8').read()

if facts.get('starter_files') and re.search(r'no\s+database\s+(file\s+)?is\s+(bundled|shipped|included)', html, re.I):
    sys.exit('guide says "No database is bundled", but the ZIP contains data/starter/*.mmdb')

unknown = []
def put(m):
    key = m.group(2)
    if key not in facts:
        unknown.append(key)
        return m.group(0)
    return m.group(1) + htmlmod.escape(str(facts[key]), quote=False) + m.group(3)

html = re.sub(r'(<(?:span|code|b|strong|pre)[^>]*\sdata-build="([a-z0-9_-]+)"[^>]*>)[^<]*(</(?:span|code|b|strong|pre)>)', put, html)
# The guide must not send more than 100 files to GitHub in one upload (QA 1.2.2, M-05).
for k in ('gh_docs', 'gh_mid', 'gh_rest'):
    if int(facts.get(k, 0)) > 100:
        sys.exit('GitHub upload batch %s has %s files (more than 100)' % (k, facts[k]))
# Step 6 must tell Windows users to leave out the dot names too (QA 1.2.3, V-03).
m = re.search(r'<tr><td>8</td><td>העלאה שלישית.*?</tr>', html, re.S)
if not m or '.gitignore' not in m.group(0) or '.wordpress-org' not in m.group(0):
    sys.exit('chapter 7, step 8 must tell Windows users to leave out .gitignore and .wordpress-org (else GitHub gets more than 100 files)')
if 'data-build="gitignore"' not in html:
    sys.exit('the guide has no data-build="gitignore" block: the .gitignore shown would not match the source')
if unknown:
    sys.exit('unknown data-build keys in the guide: ' + ', '.join(sorted(set(unknown))))
open(path, 'w', encoding='utf-8').write(html)
print('guide updated:', path)
