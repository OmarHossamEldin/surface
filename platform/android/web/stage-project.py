#!/usr/bin/env python3
import hashlib
import json
import os
import re
import sys
import zipfile
from pathlib import Path
from xml.etree import ElementTree as ET

project, output, stage = map(Path, sys.argv[1:4])
app_id, label = sys.argv[4:]
if not re.fullmatch(r'[A-Za-z][\w]*(?:\.[A-Za-z][\w]*)+', app_id, re.ASCII):
    sys.exit('Invalid Android application ID')
if output.is_relative_to(project):
    sys.exit('APK output must be outside project')
config_file = Path(os.environ.get('SURFACE_WEB_CONFIG', str(project / 'surface.web.json')))
config = json.loads(config_file.read_text()) if config_file.exists() else {'public': 'public', 'entry': 'index.php', 'mode': 'web'}
if config.get('mode') != 'web':
    sys.exit('Expected web mode')
if Path(config['public']).is_absolute() or Path(config['entry']).is_absolute():
    sys.exit('Public and entry paths must be relative')
public = (project / config['public']).resolve()
entry = (public / config['entry']).resolve()
if not public.is_relative_to(project) or not entry.is_relative_to(public) or not entry.is_file() or entry.suffix != '.php':
    sys.exit('Expected public directory and PHP front controller within project')
archive = stage / 'assets/project.zip'
with zipfile.ZipFile(archive, 'w', zipfile.ZIP_DEFLATED) as z:
    for path in sorted(project.rglob('*')):
        rel = path.relative_to(project)
        if any(part in {'.git', '.surface', 'node_modules', '.env', 'auth.json', '.npmrc', 'target'} or part.startswith('.env.') for part in rel.parts):
            continue
        if path.suffix.lower() in {'.pem', '.key', '.p12', '.pfx'} or path.name in {'id_rsa', 'id_ed25519'}:
            continue
        if path.is_symlink():
            sys.exit(f'Project symlinks are unsupported: {rel}')
        if path.is_file() or path.is_dir():
            z.write(path, rel)
with archive.open('rb') as stream:
    version = hashlib.file_digest(stream, 'sha256').hexdigest()
(stage / 'assets/config.json').write_text(json.dumps({'public': str(public.relative_to(project)), 'entry': str(entry.relative_to(public)), 'version': version}))
ns = 'http://schemas.android.com/apk/res/android'
ET.register_namespace('android', ns)
def attrs(**values):
    return {f'{{{ns}}}{k}': str(v) for k, v in values.items()}
manifest = ET.Element('manifest', {'package': app_id})
ET.SubElement(manifest, 'uses-sdk', attrs(minSdkVersion=33, targetSdkVersion=33))
ET.SubElement(manifest, 'uses-permission', attrs(name='android.permission.INTERNET'))
app = ET.SubElement(manifest, 'application', attrs(label=label, allowBackup='false', extractNativeLibs='true', networkSecurityConfig='@xml/network_security_config'))
activity = ET.SubElement(app, 'activity', attrs(name='dev.surfacephp.web.WebActivity', exported='true', launchMode='singleTask', configChanges='orientation|screenSize|smallestScreenSize|screenLayout|keyboard|keyboardHidden|uiMode|assetsPaths', windowSoftInputMode='adjustResize'))
intent = ET.SubElement(activity, 'intent-filter')
ET.SubElement(intent, 'action', attrs(name='android.intent.action.MAIN'))
ET.SubElement(intent, 'category', attrs(name='android.intent.category.LAUNCHER'))
ET.ElementTree(manifest).write(stage / 'AndroidManifest.xml', encoding='utf-8', xml_declaration=True)
