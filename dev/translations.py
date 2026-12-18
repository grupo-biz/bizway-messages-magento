#!/usr/bin/env python3
"""Writes i18n/*.csv and fails when a text of the module has no translation. Run it after changing a text."""
import csv, glob, os, re, sys

os.chdir(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..'))
LANGUAGES = ['pt_BR', 'es_ES', 'it_IT', 'de_DE']
T = {}
for line in open('dev/translations.txt', encoding='utf-8').read().strip().split('\n\n'):
    parts = line.split('\n')
    if len(parts) != 5:
        sys.exit('Needs 5 lines (en, pt, es, it, de): ' + parts[0])
    T[parts[0]] = parts[1:]

used = set()
for f in glob.glob('**/*.ph*', recursive=True):
    if not f.startswith(('Test/', 'dev/', 'vendor/')):
        used.update(re.findall(r"__\(\s*'((?:[^'\\]|\\.)*)'", open(f, encoding='utf-8').read()))
for f in glob.glob('view/**/*.js', recursive=True):
    used.update(re.findall(r"\$t\('((?:[^'\\]|\\.)*)'", open(f, encoding='utf-8').read()))
for f in glob.glob('etc/**/*.xml', recursive=True) + glob.glob('view/**/*.xml', recursive=True):
    s = open(f, encoding='utf-8').read()
    used.update(re.findall(r'title="([^"]+)" translate', s))
    used.update(re.findall(r'<(?:label|comment|title|message)(?: translate="true")?>([^<]+)<', s))

problems = ['Not translated: ' + x for x in sorted(used - set(T))] + ['Not used: ' + x for x in sorted(set(T) - used)]
for text, translations in T.items():
    marks = sorted(re.findall(r'%1|\{\w+\}|<a href="%1">', text))
    problems += [f'Marks differ: {t}' for t in translations if sorted(re.findall(r'%1|\{\w+\}|<a href="%1">', t)) != marks]
if problems:
    sys.exit('\n'.join(problems))
os.makedirs('i18n', exist_ok=True)
for i, language in enumerate(['en_US'] + LANGUAGES):
    with open(f'i18n/{language}.csv', 'w', encoding='utf-8', newline='') as out:
        w = csv.writer(out, quoting=csv.QUOTE_ALL, lineterminator='\n')
        for text in sorted(T):
            w.writerow([text, text if i == 0 else T[text][i - 1]])
print(len(T), 'texts in', len(LANGUAGES) + 1, 'languages')
