# Kurage 洪水・内水ハザードマップ — 設置手順

住所から洪水・内水の浸水想定を返すシステムを、自社のサーバーに置く手順です。

## 用意するもの

| 項目 | 目安 |
| --- | --- |
| OS | Linux（Ubuntu 22.04 で動作確認） |
| CPU / メモリ | 2コア・4GB以上（取り込み中は ogr2ogr が 1コアを使います） |
| ディスク | 全国分で約 60GB（配布 zip 約10GB ＋ PostGIS）。名古屋周辺の2メッシュだけなら約 6GB |
| ソフト | Docker、Docker Compose v2、Python 3.10以上、GDAL（`ogr2ogr`） |
| 通信 | 国土交通省・名古屋市のサイトからデータを取得します（初回のみ） |

外部の有料APIは使いません。ランニングコストはサーバー代だけです。

## 0. 取得する

```bash
git clone https://github.com/katsushi2441/kflood.git
cd kflood
```

## 1. データベースを立てる

```bash
cp .env.example .env      # KFLOOD_PG_DIR を別ディスクにするならここで
docker compose up -d
```

コンテナ名は `kflood-db` に固定です（`docker-compose.yml` の `container_name`）。同じ名前のコンテナが既にある機械では、
`docker-compose.yml` の `container_name` を別の名前に変えてから起動してください。

### `.env` はシェルに読み込んでから使う

取り込みスクリプトと手で起動するアプリは、`.env` を**自分では読みません**（シェルの環境変数を読みます）。
読み込まないと、`.env` でポートやパスワードを変えても既定値（DB `127.0.0.1:55434`）につながり、
`KFLOOD_A31_PREFIX` も旧版の既定値 `A31-22` のままになって `/healthz` の `flood_vintage` が `null` になります。
以降の手順は、同じ端末で一度これを実行してから進めてください（systemd で常駐させる場合は unit の `EnvironmentFile=` が読みます）。

```bash
set -a; . ./.env; set +a
```

PostGIS が `127.0.0.1:55434` で起動します。パスワードは `KFLOOD_DB_PASS` で変えられます（既定 `kflood_local`）。
**外部に公開する場合は必ず変えてください。**

## 2. Python の環境を作る

```bash
sudo apt install -y gdal-bin
python3 -m venv .venv
.venv/bin/pip install -r requirements.txt
```

## 3. データを取り込む

まず名古屋周辺の1次メッシュで試すことをおすすめします（5236 = 名古屋市の大部分、5237 = 三河）。

```bash
.venv/bin/python scripts/load_a31b.py 5236 5237
.venv/bin/python scripts/load_nagoya_naisui.py
```

2メッシュの取り込みは、2026-12-19 の実測で約13分・配布 zip 約160MB・DB 約0.9GB（洪水 2,036,464 面）でした。

`load_nagoya_naisui.py` は、名古屋市の配布元（nui-ngy-bosai.jp）に接続できないと各データに「失敗」と出し、
最後に `合計 0 面` と表示して**正常終了します**（2026-12-19 の検証では配布元が応答せず、この状態でした）。
終わったら出力の面数を必ず確かめ、0 面なら時間を置いて再実行してください。内水が入るまで、判定結果の `naisui` は `uncovered`（未収録）のままです。

全国分は次のとおりです。回線にもよりますが 1〜2 時間かかります。途中で止めても再実行すれば続きから入ります。

```bash
.venv/bin/python scripts/load_a31b.py all
```

国の洪水データは、国土数値情報「洪水浸水想定区域（1次メッシュ単位）」の **A31b（毎年5月に前年度版へ更新）** を使います。
`scripts/load_a31.py` は旧識別子 A31 第4.0版（2022年度で更新終了）用で、過去の取り込みを再現するとき以外は使いません。
取り込んだ版は `.env` の `KFLOOD_A31_PREFIX`（A31b 2025年度版なら `A31b-25`）で画面と判定に伝えます。

取り込みが終わると、使ったデータの出典と時点が `datasets` 表に、取り込んだ1次メッシュが `meshes` 表に記録されます。
**この記録が無い場所は「未収録」と返し、「区域外」とは言いません。**

### 1次メッシュ番号の求め方

緯度を1.5倍した整数（2桁）＋ 経度から100を引いた整数（2桁）。名古屋（北緯35.17・東経136.9）なら 52 と 36 で `5236`。
都道府県コード（愛知=23）を渡すと、その県を含む矩形のメッシュをまとめて取り込みます。

## 4. 起動する

```bash
set -a; . ./.env; set +a     # まだなら。KFLOOD_A31_PREFIX などを渡すため
.venv/bin/uvicorn app.main:app --host 127.0.0.1 --port 18386
```

常駐させる場合は `systemd/kflood.service` を使います。中の `WorkingDirectory`・`EnvironmentFile`・`ExecStart` は配布元の設置場所のパスなので、
`git clone` した場所に直してからコピーしてください。

```bash
cp systemd/kflood.service ~/.config/systemd/user/
systemctl --user daemon-reload
systemctl --user enable --now kflood.service
```

## 5. 動作を確認する

```bash
curl http://127.0.0.1:18386/healthz
curl -G 'http://127.0.0.1:18386/api/check' --data-urlencode 'q=愛知県名古屋市中川区富田町大字千音寺'
```

日本語の住所は `-G --data-urlencode` で渡してください。URL にそのまま書くと、アプリが `Invalid HTTP request received.` として受け付けません。

`/healthz` に取り込んだメッシュ数（`flood_meshes`）・面数（`flood_polygons`）・データ時点（`flood_vintage`）が返れば成功です。
`flood_vintage` が `null` なら `KFLOOD_A31_PREFIX` が渡っていません（1. の `.env` の読み込みを確認）。

5236・5237 を取り込んだ場合、上の住所では `"national":{"status":"inside", ... "max":{"rank":2,"label":"0.5m以上3.0m未満"...}` と
浸水継続時間が返ります。取り込んでいない地域（例: 東京都）の住所は `"status":"uncovered"`（未収録）になります。

## 6. レンタルサーバーから公開する（任意）

`php/kflood.php` は、PHP が動くレンタルサーバーから自社サーバーの :18386 へ中継するためのものです。
同じディレクトリに `kflood_config.php` を置きます。

```php
<?php
define("KFLOOD_BACKEND", "http://あなたのサーバー:18386");
```

公開URLは `https://あなたのドメイン/kflood.php/`（末尾スラッシュ）です。

## 7. 地図で見る（/map/）

住所判定に加えて、`/map/` で地図に重ねて見られます。追加の設定はありませんが、次の点だけ確認してください。

- 内水と国土数値情報のベクタータイルは PostGIS 3.x の `ST_AsMVT` で生成し、`data/tiles/` にディスクキャッシュします。名古屋市の範囲だけでも数百MB になるので、大きいディスクに置いて `data/tiles` からシンボリックリンクを張るのが安全です。
- 初回アクセスの待ちを無くすには `python3 scripts/warm_tiles.py`（既定は名古屋市の範囲、z12〜15）。他の自治体を足したら `scripts/warm_tiles.py` の外接矩形を変えて実行してください。
- 地図ライブラリ（MapLibre GL JS）は cdnjs から、地図の下地は地理院タイル、洪水の色は国土交通省「重ねるハザードマップ」の配信タイルから読みます。閲覧者のブラウザがインターネットに出られる必要があります（サーバー側は不要）。
- 出典表示（地理院タイル／ハザードマップポータルサイト／自治体データのライセンス）は地図の右下に自動で出ます。消さないでください。
- 地図をクリックしたときの判定は `/api/check?lat=&lon=` を使います。住所判定と同じレート制限がかかります。

## 8. データの更新（年1回・5月）

国土数値情報 A31b は毎年5月に前年度版へ更新されます（2026年5月に2025年度版）。稼働中の判定を止めずに入れ替える手順です。

1. `scripts/load_a31b.py` の `BASE`・`LIST_PAGE`・`VINTAGE`・キー接頭辞を新しい版（例 `A31b-26`）に合わせる。
2. 空の作業表を作って、そこへ全国分を入れる（本番の `flood` 表はそのまま）。

   ```bash
   docker exec -i kflood-db psql -U postgres -d kflood -c "CREATE TABLE IF NOT EXISTS flood_new (LIKE flood INCLUDING ALL);"
   KFLOOD_FLOOD_TABLE=flood_new .venv/bin/python scripts/load_a31b.py all --force
   ```

3. 入れ替える（表の名前を付け替え、旧版の `datasets` 行を消し、タイルのキャッシュを捨てる）。

   ```bash
   .venv/bin/python scripts/swap_a31.py --old-prefix A31-22 --new-prefix A31b-25
   ```

4. `.env` の `KFLOOD_A31_PREFIX` を新しい接頭辞にして `systemctl --user restart kflood.service`。`/about` の「データ基準年度（版）」で確認する。
5. 名古屋市の内水は市が改定したら `scripts/load_nagoya_naisui.py --force` を実行してください。

## 9. 他の自治体の内水を足す

`scripts/load_nagoya_naisui.py` の `DATASETS` に1件足します。必要なのは配布 zip の URL・浸水深の属性名・
座標系（.prj があれば自動）・出典表記・データ時点です。`area` にその自治体名を入れると、住所にその名前が含まれる
ときだけ内水を判定します。
