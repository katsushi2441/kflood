#!/usr/bin/env python3
"""Kurage 洪水・内水ハザードマップ（kflood）／Kurage 重説 災害項目チェック の MCP サーバー（stdio・Python 標準ライブラリだけ・2026-12-05）。

AI アシスタントや AI エージェントが、物件の住所について、重要事項説明の災害項目と、洪水・内水・高潮の浸水想定を、
「自分の記憶」ではなく、データ時点つきの公開データの判定で答えられるようにする。
中身は kflood の HTTP API（/api/juyo・/api/check）を呼ぶだけ。**判定は kflood が決めたもの**で、このサーバーも AI も結論を変えない。書き込みはしない。
  - juyo_check  … 重要事項説明の災害項目（造成宅地防災区域・土砂災害警戒区域・津波災害警戒区域・水害ハザードマップの所在地）を根拠条文とデータ時点つきで。
                   判定できない項目は「当社データなし」などで返し、「該当なし」とは言わない（judged=false）
  - hazard_check … 洪水（想定最大規模・計画規模・浸水継続時間・家屋倒壊等氾濫想定区域）・内水・高潮の浸水想定と海抜、行動の目安

  claude mcp add kflood -- python3 /path/to/kflood_mcp.py
  環境変数 KFLOOD_API … kflood の場所（既定 http://127.0.0.1:18386/）
"""
import json
import os
import sys
import urllib.error
import urllib.parse
import urllib.request

API = os.environ.get('KFLOOD_API', 'http://127.0.0.1:18386/').rstrip('/') + '/'
VERSION = '1.0.0'


def get(path, q):
    req = urllib.request.Request(API + path + '?' + urllib.parse.urlencode(q), headers={'User-Agent': 'kflood-mcp/' + VERSION})
    try:
        with urllib.request.urlopen(req, timeout=90) as r:
            return json.load(r)
    except urllib.error.HTTPError as e:
        try:
            msg = json.load(e).get('detail')
        except Exception:  # noqa: BLE001
            msg = None
        raise ValueError(msg or f'kflood が {e.code} を返しました')
    except urllib.error.URLError as e:
        raise ValueError(f'kflood につながりません（{API}）: {e.reason}')


def juyo(a):
    addr = str(a.get('address') or '').strip()
    if not addr:
        raise ValueError('address（物件の住所）を渡してください')
    d = get('api/juyo', {'q': addr})
    return {
        '住所': d.get('address'), '緯度経度': {'lat': d.get('lat'), 'lon': d.get('lon')}, '判定日時': d.get('checked_at'),
        '重説の災害項目': [{'号': r.get('no'), '項目': r.get('name'), '根拠': r.get('law'), '結果': r.get('verdict'),
                       '当社で判定した': bool(r.get('judged')), '中身': r.get('detail'), 'データ時点': r.get('vintage') or None,
                       '注意': r.get('note')} for r in d.get('items') or []],
        '参考（別の号で説明が要るもの）': [{'項目': r.get('name'), '根拠': r.get('law'), '結果': r.get('verdict'), '中身': r.get('detail'),
                                 'データ時点': r.get('vintage') or None} for r in d.get('reference') or []],
        '画面': d.get('page'), 'note': d.get('note'),
    }


def hazard(a):
    q = {}
    if a.get('lat') is not None and a.get('lon') is not None:
        q.update(lat=a['lat'], lon=a['lon'])
    elif a.get('address'):
        q['q'] = a['address']
    else:
        raise ValueError('address か lat/lon を渡してください')
    d = get('api/check', q)
    nat, nai, tks = d.get('national') or {}, d.get('naisui') or {}, d.get('takashio') or {}
    lab = lambda x: (x or {}).get('label')
    return {
        '住所': d.get('address'), '緯度経度': {'lat': d.get('lat'), 'lon': d.get('lon')}, '判定日時': d.get('checked_at'),
        '洪水': {'状態': nat.get('status'), '想定最大規模': lab(nat.get('max')), '計画規模': lab(nat.get('planned')),
               '浸水継続時間': lab(nat.get('duration')), '家屋倒壊等氾濫想定区域': nat.get('collapse') or []},
        '内水': {'状態': nai.get('status'), '地域': nai.get('area'), '浸水深': nai.get('depth_label'), '継続時間': nai.get('minutes_label')},
        '高潮': {'状態': tks.get('status'), '地域': tks.get('area'), '浸水深': tks.get('depth_label'), '継続時間h': tks.get('hours')},
        '海抜': d.get('elevation'), '行動の目安': d.get('guidance'), '気づき': d.get('notes'),
        'データ': d.get('datasets'), '注意': d.get('disclaimer'),
        'note': 'status が outside は「区域外」、uncovered・not_loaded などは「未収録（判定していない）」。未収録を区域外と言わないこと。',
    }


ADDR = {'type': 'string', 'description': '住所（例: 愛知県名古屋市中川区尹田町）'}
TOOLS = [
    {'name': 'juyo_check',
     'description': '物件の住所について、重要事項説明の災害項目（造成宅地防災区域・土砂災害警戒区域・津波災害警戒区域・水害ハザードマップにおける所在地）を、'
                    '根拠条文とデータ時点つきで返す。宅地造成等工事規制区域・災害危険区域・津波浸水想定も参考で返す。'
                    '判定できない項目は「当社データなし」「確認できない」で返すので、「該当なし」と言い換えないこと。',
     'inputSchema': {'type': 'object', 'required': ['address'], 'properties': {'address': ADDR}}},
    {'name': 'hazard_check',
     'description': '住所か緯度経度について、洪水（想定最大規模・計画規模・浸水継続時間・家屋倒壊等氾濫想定区域）・内水・高潮の浸水想定と海抜、'
                    '立退き避難か垂直避難かの目安を、出典とデータ時点つきで返す。',
     'inputSchema': {'type': 'object', 'properties': {'address': ADDR, 'lat': {'type': 'number'}, 'lon': {'type': 'number'}}}},
]
FN = {'juyo_check': juyo, 'hazard_check': hazard}


def send(o):
    sys.stdout.write(json.dumps(o, ensure_ascii=False) + '\n')
    sys.stdout.flush()


def main():
    for line in sys.stdin:
        line = line.strip()
        if not line:
            continue
        try:
            m = json.loads(line)
        except ValueError:
            send({'jsonrpc': '2.0', 'id': None, 'error': {'code': -32700, 'message': 'Parse error'}})
            continue
        mid, method, p = m.get('id'), m.get('method', ''), m.get('params') or {}
        if mid is None:
            continue
        if method == 'initialize':
            send({'jsonrpc': '2.0', 'id': mid, 'result': {
                'protocolVersion': p.get('protocolVersion', '2025-06-18'), 'capabilities': {'tools': {}},
                'serverInfo': {'name': 'kflood', 'version': VERSION},
                'instructions': 'Kurage 洪水・内水ハザードマップ／重説 災害項目チェックの判定を読む窓口です。物件の重要事項説明の災害項目を下調べする、'
                                '洪水・内水・高潮の浸水想定を説明する、といった使い方をします。結果は返ってきた判定とデータ時点をそのまま使い、'
                                '「当社データなし」「確認できない」「未収録」を「該当なし」「区域外」と言い換えないでください。'
                                '重要事項説明そのものではなく調査の下ごしらえであること、説明には自治体の図面を使うこと、'
                                '住所の座標は町丁目の代表点なので境目の近くは地番で確かめることを添えてください。何も書き換えません。'}})
        elif method == 'ping':
            send({'jsonrpc': '2.0', 'id': mid, 'result': {}})
        elif method == 'tools/list':
            send({'jsonrpc': '2.0', 'id': mid, 'result': {'tools': TOOLS}})
        elif method == 'tools/call':
            name, args = p.get('name', ''), p.get('arguments') or {}
            if name not in FN:
                send({'jsonrpc': '2.0', 'id': mid, 'result': {'content': [{'type': 'text', 'text': f'この道具は使えません: {name}'}], 'isError': True}})
                continue
            try:
                text, err = json.dumps(FN[name](args), ensure_ascii=False, indent=1), False
            except (ValueError, KeyError, TypeError) as e:
                text, err = str(e), True
            send({'jsonrpc': '2.0', 'id': mid, 'result': {'content': [{'type': 'text', 'text': text}], 'isError': err}})
        else:
            send({'jsonrpc': '2.0', 'id': mid, 'error': {'code': -32601, 'message': f'Method not found: {method}'}})


if __name__ == '__main__':
    main()
