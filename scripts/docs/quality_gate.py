#!/usr/bin/env python3
"""Fail-closed owner-local documentation quality evidence gate.
This verifies attestations and their exact files; humans/agents must actually review.
"""
import argparse, hashlib, json, re, subprocess
from pathlib import Path

MANIFEST = 'docs/documentation-release/quality.json'
TEXT = ('task_and_prerequisites', 'steps_and_ui_labels', 'fields_and_effects',
        'variants_errors_permissions', 'result_verified', 'canonical_links')
VIDEO = ('story_result', 'ui_navigation', 'cursor_and_clicks', 'zoom_framing',
         'voice_sync', 'captions', 'intro_original_music', 'cover_identity',
         'outro_support', 'background_music', 'playback', 'article_consistency')
SHOTS = ('real_ui', 'synthetic_identity', 'red_outline_zoom', 'legibility')

def digest(path): return hashlib.sha256(path.read_bytes()).hexdigest()

def verify(root):
    root = Path(root).resolve()
    tracked = set(subprocess.check_output(['git','-C',str(root),'ls-files','-z'],text=True).split('\0'))
    def file(name):
        if not isinstance(name,str) or name not in tracked:
            raise ValueError('QUALITY_BLOCK: evidence must be tracked: ' + str(name))
        path = root / name
        if path.is_symlink() or not path.resolve().is_relative_to(root) or not path.is_file():
            raise ValueError('QUALITY_BLOCK: unsafe/missing input: ' + name)
        return path
    manifest = json.loads(file(MANIFEST).read_text())
    if manifest.get('schema') != 1 or manifest.get('status') != 'ready-for-user-review':
        raise ValueError('QUALITY_BLOCK: quality review incomplete')
    producer,reviewer=manifest.get('producer','').strip(),manifest.get('reviewer','').strip()
    if not producer or not reviewer or producer==reviewer:
        raise ValueError('QUALITY_BLOCK: independent reviewer required')
    inputs=manifest.get('inputs',{})
    if not inputs: raise ValueError('QUALITY_BLOCK: missing exact reviewed inputs')
    for name,sha in inputs.items():
        if name==MANIFEST or digest(file(name))!=sha:
            raise ValueError('QUALITY_BLOCK: reviewed input changed: '+name)
    def bound(name):
        if name not in inputs: raise ValueError('QUALITY_BLOCK: unbound input: '+str(name))
        return file(name)
    catalog_path=manifest.get('catalog')
    catalog=json.loads(bound(catalog_path).read_text())
    pages=catalog.get('pages',[])
    ids=[p.get('id') for p in pages]
    if not ids or None in ids or len(ids)!=len(set(ids)):
        raise ValueError('QUALITY_BLOCK: invalid page inventory')
    reviews=manifest.get('pages',{})
    if set(reviews)!=set(ids): raise ValueError('QUALITY_BLOCK: every catalog page needs review')
    coverage=json.loads(bound(manifest.get('coverage')).read_text())
    elements=coverage.get('elements',[])
    if coverage.get('inventoryReviewed') is not True or not elements:
        raise ValueError('QUALITY_BLOCK: coverage inventory not reviewed')
    seen=set()
    for element in elements:
        identity=element.get('id');page_id=element.get('pageId');anchor=element.get('anchor','')
        if not identity or identity in seen or page_id not in reviews or not anchor or element.get('status')!='reviewed':
            raise ValueError('QUALITY_BLOCK: unexplained coverage element')
        seen.add(identity)
        article=bound(reviews[page_id].get('article')).read_text()
        if not (f'id="{anchor}"' in article or f"id='{anchor}'" in article or re.search(r'^#{1,6}\s+.*\{#'+re.escape(anchor)+r'\}',article,re.M)):
            raise ValueError('QUALITY_BLOCK: coverage anchor does not exist: '+anchor)
        if len(element.get('explanationEvidence','').strip())<30:
            raise ValueError('QUALITY_BLOCK: inventory label is not a substantive explanation')
    def checks(page, group, required):
        for key in required:
            check=page.get(group,{}).get(key,{})
            if check.get('status')!='passed' or len(check.get('note','').strip())<20:
                raise ValueError('QUALITY_BLOCK: unchecked '+group+'.'+key)
            bound(check.get('evidence'))
    for page_id,page in reviews.items():
        bound(page.get('article'));checks(page,'textChecks',TEXT)
        # Only the core's link-only getting-started itinerary is exempt from video.
        navigation=page_id=='primeros-pasos.itinerario' and catalog.get('owner')=='core'
        if navigation: continue
        checks(page,'screenshotChecks',SHOTS)
        shots=page.get('screenshots',[])
        if not shots:raise ValueError('QUALITY_BLOCK: missing screenshots')
        for shot in shots:bound(shot)
        bound(page.get('video'));bound(page.get('captions'));bound(page.get('recordingScript'))
        bound(page.get('scenarioEvidence'));checks(page,'videoChecks',VIDEO)
        segments=page.get('segments',[])
        if [s.get('kind') for s in segments]!=['intro','cover','walkthrough','outro']:
            raise ValueError('QUALITY_BLOCK: intro/cover/walkthrough/outro required')
        previous=0
        for s in segments:
            if abs(s.get('start',-1)-previous)>.15 or s.get('end',0)<=s.get('start',0):
                raise ValueError('QUALITY_BLOCK: invalid segment timing')
            previous=s['end']
        if previous>300 or (previous>120 and len(page.get('durationReason','').strip())<20):
            raise ValueError('QUALITY_BLOCK: duration exceeds editorial policy')
        if page.get('voiceStatus') not in ('final','provisional-local','silent-provisional'):
            raise ValueError('QUALITY_BLOCK: undeclared voice status')
    return {'status':'quality-reviewed-not-user-approved','pages':len(reviews),'elements':len(elements),
            'qualitySha256':digest(root/MANIFEST)}

if __name__=='__main__':
    parser=argparse.ArgumentParser();parser.add_argument('--root',default='.');args=parser.parse_args()
    try: print(json.dumps(verify(args.root)))
    except (ValueError,KeyError,TypeError,OSError) as error: parser.exit(1,str(error)+'\n')
