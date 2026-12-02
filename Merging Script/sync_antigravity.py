#!/usr/bin/env python3
"""
Antigravity Automated Two-Way Conversation Sync Engine
=====================================================
Supports:
  1. Office -> Home (Direct sync from extracted folder or zip bundle)
  2. Home -> Office (Export package or import bundle)
  3. Live Language Server RPC update (instant UI reflection, no reload needed)
  4. Automatic workspace URI adaptation (wamp64 <-> laragon)
  5. Title & FTS search index repair (prevents raw prompts or Untitled Conversation)
"""

import os
import sys
import glob
import json
import shutil
import sqlite3
import zipfile
import datetime
import urllib.request
import urllib.error

# ----------------- PATH CONFIGURATION -----------------
HOME_ANTIGRAVITY = os.path.expanduser(r'~/.gemini/antigravity')
HOME_WORKSPACE_PATH = r'c:\laragon\www\New folder\pms_badar'
HOME_WORKSPACE_URI = 'file:///c:/laragon/www/New%20folder/pms_badar'
HOME_WORKSPACE_URI_ALT = 'file:///c%3A/laragon/www/New%20folder/pms_badar'
HOME_PROJECT_ID = '30f67968-7c59-47f4-8e91-717a3a3a88d6'

OFFICE_EXTRACTED_DEFAULT = r'C:\Users\abdul\.gemini\gemini\.gemini\antigravity'
OFFICE_WORKSPACE_PATH = r'c:\wamp64\www\pms_badar'
OFFICE_WORKSPACE_URI = 'file:///c:/wamp64/www/pms_badar'
OFFICE_WORKSPACE_URI_ALT = 'file:///c%3A/wamp64/www/pms_badar'
OFFICE_PROJECT_ID = 'b3b223ed-7001-4932-b9c5-71c37c574c31'

# Step-count comparison (steps > tgt_info['step_count']) protects newer work in both directions
HOME_PROTECTED_CHATS = set()

# ----------------- PROTOBUF UTILITIES -----------------
def parse_varint(data, pos):
    res = 0
    shift = 0
    while True:
        b = data[pos]
        pos += 1
        res |= (b & 0x7f) << shift
        if not (b & 0x80):
            break
        shift += 7
    return res, pos

def encode_varint(val):
    res = bytearray()
    while val > 0x7f:
        res.append((val & 0x7f) | 0x80)
        val >>= 7
    res.append(val & 0x7f)
    return bytes(res)

def encode_tag(field_num, wire_type):
    return encode_varint((field_num << 3) | wire_type)

def parse_fields_list(data):
    pos = 0
    fields = []
    while pos < len(data):
        tag, pos = parse_varint(data, pos)
        wire_type = tag & 7
        field_num = tag >> 3
        if wire_type == 0:
            val, pos = parse_varint(data, pos)
            fields.append((field_num, wire_type, val))
        elif wire_type == 1:
            val = data[pos:pos+8]
            pos += 8
            fields.append((field_num, wire_type, val))
        elif wire_type == 2:
            length, pos = parse_varint(data, pos)
            val = data[pos:pos+length]
            pos += length
            fields.append((field_num, wire_type, val))
        elif wire_type == 5:
            val = data[pos:pos+4]
            pos += 4
            fields.append((field_num, wire_type, val))
        else:
            raise ValueError(f"Unknown wire type {wire_type}")
    return fields

def serialize_fields(fields):
    out = bytearray()
    for fn, wt, val in fields:
        out.extend(encode_tag(fn, wt))
        if wt == 0:
            out.extend(encode_varint(val))
        elif wt in (1, 5):
            out.extend(val)
        elif wt == 2:
            out.extend(encode_varint(len(val)))
            out.extend(val)
    return bytes(out)

def get_workspace_replacements(is_target_home):
    """Returns ordered (src_bytes, dst_bytes) pairs for workspace & project_id migration."""
    if is_target_home:
        return [
            (b'file:///c:/wamp64/www/pms_badar', b'file:///c:/laragon/www/New%20folder/pms_badar'),
            (b'file:///c%3A/wamp64/www/pms_badar', b'file:///c%3A/laragon/www/New%20folder/pms_badar'),
            (b'c:\\\\wamp64\\\\www\\\\pms_badar', b'c:\\\\laragon\\\\www\\\\New folder\\\\pms_badar'),
            (b'C:\\\\wamp64\\\\www\\\\pms_badar', b'c:\\\\laragon\\\\www\\\\New folder\\\\pms_badar'),
            (b'c:\\wamp64\\www\\pms_badar', b'c:\\laragon\\www\\New folder\\pms_badar'),
            (b'C:\\wamp64\\www\\pms_badar', b'c:\\laragon\\www\\New folder\\pms_badar'),
            (b'c:/wamp64/www/pms_badar', b'c:/laragon/www/New folder/pms_badar'),
            (b'C:/wamp64/www/pms_badar', b'c:/laragon/www/New folder/pms_badar'),
            (OFFICE_PROJECT_ID.encode('utf-8'), HOME_PROJECT_ID.encode('utf-8')),
        ]
    return [
        (b'file:///c:/laragon/www/New%20folder/pms_badar', b'file:///c:/wamp64/www/pms_badar'),
        (b'file:///c%3A/laragon/www/New%20folder/pms_badar', b'file:///c%3A/wamp64/www/pms_badar'),
        (b'c:\\\\laragon\\\\www\\\\New folder\\\\pms_badar', b'c:\\\\wamp64\\\\www\\\\pms_badar'),
        (b'C:\\\\laragon\\\\www\\\\New folder\\\\pms_badar', b'c:\\\\wamp64\\\\www\\\\pms_badar'),
        (b'c:\\laragon\\www\\New folder\\pms_badar', b'c:\\wamp64\\www\\pms_badar'),
        (b'C:\\laragon\\www\\New folder\\pms_badar', b'c:\\wamp64\\www\\pms_badar'),
        (b'c:/laragon/www/New folder/pms_badar', b'c:/wamp64/www/pms_badar'),
        (b'C:/laragon/www/New folder/pms_badar', b'c:/wamp64/www/pms_badar'),
        (HOME_PROJECT_ID.encode('utf-8'), OFFICE_PROJECT_ID.encode('utf-8')),
    ]

def _is_printable_utf8(b):
    try:
        s = b.decode('utf-8')
    except UnicodeDecodeError:
        return False
    return all(ch == '\n' or ch == '\r' or ch == '\t' or ord(ch) >= 0x20 for ch in s)

def rewrite_protobuf_bytes(data, replacements):
    """Recursively rewrites matching strings inside a protobuf payload and recalculates varint lengths."""
    if not data or not any(src in data for src, _ in replacements):
        return data
    try:
        fields = parse_fields_list(data)
    except Exception:
        return data

    changed = False
    new_fields = []
    for fn, wt, val in fields:
        if wt == 2 and any(src in val for src, _ in replacements):
            new_val = val
            # Try nested protobuf first (so 0x0a/0x0d/0x09 tags are not misread as plain text)
            parsed_sub = False
            if len(val) >= 2:
                try:
                    sub = parse_fields_list(val)
                    if sub and serialize_fields(sub) == val:
                        parsed_sub = True
                        new_val = rewrite_protobuf_bytes(val, replacements)
                except Exception:
                    pass
            if not parsed_sub and _is_printable_utf8(val):
                for src, dst in replacements:
                    new_val = new_val.replace(src, dst)
            if new_val != val:
                changed = True
            new_fields.append((fn, wt, new_val))
        else:
            new_fields.append((fn, wt, val))

    return serialize_fields(new_fields) if changed else data

def migrate_conversation_db(db_path, is_target_home):
    """Migrates workspace URIs and project IDs inside a conversation .db file."""
    replacements = get_workspace_replacements(is_target_home)
    needles = [src for src, _ in replacements]
    conn = sqlite3.connect(db_path)
    c = conn.cursor()
    c.execute("SELECT name FROM sqlite_master WHERE type='table'")
    tables = {r[0] for r in c.fetchall()}

    targets = [
        ('trajectory_metadata_blob', 'id', 'data'),
    ]
    updated_rows = 0
    for tbl, pk, col in targets:
        if tbl not in tables:
            continue
        c.execute(f"SELECT {pk}, CAST({col} AS BLOB) FROM {tbl} WHERE {col} IS NOT NULL")
        updates = []
        for pk_val, blob in c.fetchall():
            if isinstance(blob, bytes) and any(n in blob for n in needles):
                new_blob = rewrite_protobuf_bytes(blob, replacements)
                if new_blob != blob:
                    updates.append((new_blob, pk_val))
        if updates:
            c.executemany(f"UPDATE {tbl} SET {col} = ? WHERE {pk} = ?", updates)
            updated_rows += len(updates)

    if updated_rows:
        conn.commit()
        c.execute("PRAGMA wal_checkpoint(TRUNCATE);")
    conn.close()
    return updated_rows

def migrate_conversation_pb(pb_path, is_target_home):
    """Migrates workspace URIs and project IDs inside a conversation .pb file."""
    replacements = get_workspace_replacements(is_target_home)
    with open(pb_path, 'rb') as f:
        data = f.read()
    new_data = rewrite_protobuf_bytes(data, replacements)
    if new_data != data:
        tmp = pb_path + '.tmp'
        with open(tmp, 'wb') as f:
            f.write(new_data)
        shutil.move(tmp, pb_path)
        return True
    return False

# ----------------- LIVE LANGUAGE SERVER RPC -----------------
def get_live_hub_info(antigravity_dir):
    daemon_dir = os.path.join(antigravity_dir, 'daemon')
    if not os.path.exists(daemon_dir):
        return None
    hub_files = sorted(glob.glob(os.path.join(daemon_dir, 'hub_*.json')), key=os.path.getmtime, reverse=True)
    for hf in hub_files:
        try:
            with open(hf, 'r', encoding='utf-8') as f:
                info = json.load(f)
                port = info.get('httpPort')
                csrf = info.get('csrfToken')
                if port and csrf:
                    # Quick connectivity check
                    url = f'http://127.0.0.1:{port}/exa.language_server_pb.LanguageServerService/GetDefaultProjectDir'
                    req = urllib.request.Request(
                        url,
                        data=b'{}',
                        headers={'Content-Type': 'application/json', 'x-codeium-csrf-token': csrf}
                    )
                    with urllib.request.urlopen(req, timeout=1.5) as resp:
                        if resp.status == 200:
                            return {'port': port, 'csrf': csrf}
        except Exception:
            continue
    return None

def notify_live_language_server(antigravity_dir, updates_dict):
    """Pushes title updates live to running Language Server so UI reflects immediately."""
    hub_info = get_live_hub_info(antigravity_dir)
    if not hub_info:
        print("  [Live Server] Antigravity IDE language server is not running (disk files will load on launch).")
        return 0

    port = hub_info['port']
    csrf = hub_info['csrf']
    url = f'http://127.0.0.1:{port}/exa.language_server_pb.LanguageServerService/UpdateConversationAnnotations'
    
    success = 0
    for cid, title in updates_dict.items():
        if not title:
            continue
        payload = {
            "cascadeId": cid,
            "annotations": {"title": title},
            "mergeAnnotations": True
        }
        try:
            req = urllib.request.Request(
                url,
                data=json.dumps(payload).encode('utf-8'),
                headers={'Content-Type': 'application/json', 'x-codeium-csrf-token': csrf}
            )
            with urllib.request.urlopen(req, timeout=2.0) as resp:
                if resp.status == 200:
                    success += 1
        except Exception as e:
            pass

    print(f"  [Live Server] Successfully pushed {success} live title updates to Antigravity IDE UI!")
    return success

# ----------------- SYNC CORE LOGIC -----------------
def detect_target_env(target_dir):
    """Detect whether target is Home or Office."""
    if os.path.exists(HOME_WORKSPACE_PATH):
        return 'HOME'
    elif os.path.exists(OFFICE_WORKSPACE_PATH):
        return 'OFFICE'
    return 'HOME' # fallback

def sync_antigravity(source_dir, target_dir, is_target_home=True):
    print(f"\n==================================================")
    print(f" Starting Antigravity Sync")
    print(f" Source: {source_dir}")
    print(f" Target: {target_dir}")
    print(f" Target Mode: {'HOME PC (Laragon)' if is_target_home else 'OFFICE PC (WAMP)'}")
    print(f"==================================================")

    if not os.path.exists(source_dir):
        print(f"Error: Source directory '{source_dir}' does not exist!")
        return False
    if not os.path.exists(target_dir):
        print(f"Error: Target directory '{target_dir}' does not exist!")
        return False

    # 1. Connect databases
    src_db_path = os.path.join(source_dir, 'conversation_summaries.db')
    tgt_db_path = os.path.join(target_dir, 'conversation_summaries.db')

    if not os.path.exists(src_db_path) or not os.path.exists(tgt_db_path):
        print("Error: conversation_summaries.db missing in source or target!")
        return False

    # Backup target db
    backup_archive = os.path.join(target_dir, 'backup_archive')
    os.makedirs(backup_archive, exist_ok=True)
    ts = datetime.datetime.now().strftime('%Y%m%d_%H%M%S')
    db_backup = os.path.join(backup_archive, f'conversation_summaries.db.bak_{ts}')
    shutil.copy2(tgt_db_path, db_backup)
    print(f"Backed up target database to: {os.path.basename(db_backup)}")

    conn_s = sqlite3.connect(src_db_path)
    conn_t = sqlite3.connect(tgt_db_path)
    c_s = conn_s.cursor()
    c_t = conn_t.cursor()

    # Load target conversations to compare
    c_t.execute("SELECT conversation_id, title, step_count, last_modified_time FROM conversation_summaries")
    tgt_convs = {r[0]: {'title': r[1], 'step_count': r[2] or 0, 'last_modified_time': r[3]} for r in c_t.fetchall()}

    # Load source conversations
    c_s.execute("SELECT conversation_id, title, preview, step_count, last_modified_time, workspace_uris, project_id FROM conversation_summaries")
    src_convs = c_s.fetchall()

    # Also check source FTS titles in case summary title was empty
    c_s.execute("SELECT conversation_id, title FROM conversations_fts WHERE chunk_index = -1 AND title != ''")
    src_fts_titles = dict(c_s.fetchall())

    target_ws_uri = HOME_WORKSPACE_URI_ALT if is_target_home else OFFICE_WORKSPACE_URI_ALT
    target_project_id = HOME_PROJECT_ID if is_target_home else OFFICE_PROJECT_ID

    synced_cids = set()
    live_title_updates = {}

    for row in src_convs:
        cid, title, preview, steps, lmt, ws_uris, proj_id = row
        steps = steps or 0
        
        # Use clean FTS title if summary title was blank
        if (not title or title == '') and cid in src_fts_titles:
            title = src_fts_titles[cid]
        if not preview and title:
            preview = title

        # Adapt workspace and project ID
        adapted_ws_uris = ws_uris
        if is_target_home:
            if adapted_ws_uris and 'wamp64' in adapted_ws_uris:
                adapted_ws_uris = f'["{HOME_WORKSPACE_URI_ALT}"]'
            adapted_proj_id = HOME_PROJECT_ID if (proj_id and 'b3b223ed' in proj_id) else (proj_id or HOME_PROJECT_ID)
        else:
            if adapted_ws_uris and 'laragon' in adapted_ws_uris:
                adapted_ws_uris = f'["{OFFICE_WORKSPACE_URI_ALT}"]'
            adapted_proj_id = OFFICE_PROJECT_ID if (proj_id and '30f67968' in proj_id) else (proj_id or OFFICE_PROJECT_ID)

        # Decide if we need to copy
        should_copy = False
        if cid not in tgt_convs:
            should_copy = True
            print(f"  [NEW] {cid[:8]} -> '{title}' ({steps} steps)")
        else:
            tgt_info = tgt_convs[cid]
            if cid in HOME_PROTECTED_CHATS and is_target_home:
                # Never overwrite protected chats unless explicitly required
                should_copy = False
            elif steps > tgt_info['step_count']:
                should_copy = True
                print(f"  [UPDATED] {cid[:8]} -> '{title}' (Steps: {tgt_info['step_count']} -> {steps})")
            elif (not tgt_info['title'] or tgt_info['title'] == '') and title:
                # Only title needs repair
                c_t.execute("UPDATE conversation_summaries SET title = ?, preview = ? WHERE conversation_id = ?", (title, preview, cid))
                c_t.execute("UPDATE conversations_fts SET title = ? WHERE conversation_id = ? AND chunk_index = -1", (title, cid))
                live_title_updates[cid] = title

        if should_copy:
            # 1. Copy conversation .db / .pb file and migrate workspace/project IDs inside
            for ext in ['.db', '.pb']:
                s_f = os.path.join(source_dir, 'conversations', f'{cid}{ext}')
                t_f = os.path.join(target_dir, 'conversations', f'{cid}{ext}')
                if os.path.exists(s_f):
                    os.makedirs(os.path.dirname(t_f), exist_ok=True)
                    shutil.copy2(s_f, t_f)
                    if ext == '.db':
                        migrate_conversation_db(t_f, is_target_home)
                    else:
                        migrate_conversation_pb(t_f, is_target_home)

            # 2. Copy brain directory
            s_brain = os.path.join(source_dir, 'brain', cid)
            t_brain = os.path.join(target_dir, 'brain', cid)
            if os.path.exists(s_brain):
                if os.path.exists(t_brain):
                    shutil.rmtree(t_brain, ignore_errors=True)
                shutil.copytree(s_brain, t_brain)

            # 3. Copy chapter_titles
            s_ct = os.path.join(source_dir, 'chapter_titles', f'{cid}.pb')
            t_ct = os.path.join(target_dir, 'chapter_titles', f'{cid}.pb')
            if os.path.exists(s_ct):
                os.makedirs(os.path.dirname(t_ct), exist_ok=True)
                shutil.copy2(s_ct, t_ct)

            # 4. Upsert into target conversation_summaries
            c_t.execute("PRAGMA table_info(conversation_summaries)")
            target_cols = {r[1] for r in c_t.fetchall()}
            if 'last_user_input_time' in target_cols:
                c_t.execute("""
                    INSERT INTO conversation_summaries (conversation_id, title, preview, step_count, last_modified_time, last_user_input_time, workspace_uris, project_id)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ON CONFLICT(conversation_id) DO UPDATE SET
                        title = excluded.title,
                        preview = excluded.preview,
                        step_count = excluded.step_count,
                        last_modified_time = excluded.last_modified_time,
                        last_user_input_time = excluded.last_user_input_time,
                        workspace_uris = excluded.workspace_uris,
                        project_id = excluded.project_id
                """, (cid, title, preview, steps, lmt, lmt, adapted_ws_uris, adapted_proj_id))
            else:
                c_t.execute("""
                    INSERT INTO conversation_summaries (conversation_id, title, preview, step_count, last_modified_time, workspace_uris, project_id)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                    ON CONFLICT(conversation_id) DO UPDATE SET
                        title = excluded.title,
                        preview = excluded.preview,
                        step_count = excluded.step_count,
                        last_modified_time = excluded.last_modified_time,
                        workspace_uris = excluded.workspace_uris,
                        project_id = excluded.project_id
                """, (cid, title, preview, steps, lmt, adapted_ws_uris, adapted_proj_id))

            # 5. Sync FTS entry
            c_t.execute("DELETE FROM conversations_fts WHERE conversation_id = ?", (cid,))
            c_s.execute("SELECT * FROM conversations_fts WHERE conversation_id = ?", (cid,))
            fts_rows = c_s.fetchall()
            if fts_rows:
                c_t.execute("PRAGMA table_info(conversations_fts)")
                cols = [r[1] for r in c_t.fetchall()]
                placeholders = ", ".join(["?"] * len(cols))
                for fts_r in fts_rows:
                    # replace title and workspace if chunk_index == -1
                    fts_list = list(fts_r)
                    if fts_list[1] == -1 and title:
                        fts_list[10] = title
                        fts_list[11] = 'pms_badar'
                        fts_list[12] = 'pms_badar'
                    c_t.execute(f"INSERT INTO conversations_fts ({', '.join(cols)}) VALUES ({placeholders})", fts_list)

            synced_cids.add(cid)
            if title:
                live_title_updates[cid] = title

    conn_t.commit()
    c_t.execute("PRAGMA wal_checkpoint(TRUNCATE);")
    conn_s.close()
    conn_t.close()

    # 6. Synchronize agyhub_summaries_proto.pb
    sync_proto_summaries(source_dir, target_dir, is_target_home, synced_cids=synced_cids)

    print(f"\nSynced {len(synced_cids)} conversations successfully.")

    # 7. Push updates live to running Language Server
    if live_title_updates:
        notify_live_language_server(target_dir, live_title_updates)

    print("\nSync completed successfully!")
    return True

def sync_proto_summaries(source_dir, target_dir, is_target_home, synced_cids=None):
    src_pb = os.path.join(source_dir, 'agyhub_summaries_proto.pb')
    tgt_pb = os.path.join(target_dir, 'agyhub_summaries_proto.pb')
    if not os.path.exists(src_pb) or not os.path.exists(tgt_pb):
        return

    try:
        replacements = get_workspace_replacements(is_target_home)
        with open(src_pb, 'rb') as f:
            s_top = parse_fields_list(f.read())
        with open(tgt_pb, 'rb') as f:
            t_top = parse_fields_list(f.read())

        def get_map(top_fields):
            m = {}
            for fn, wt, val in top_fields:
                if fn == 1 and wt == 2:
                    entry = parse_fields_list(val)
                    cid, obj = None, None
                    for efn, ewt, eval in entry:
                        if efn == 1:
                            cid = eval.decode('utf-8', errors='ignore')
                        elif efn == 2:
                            obj = eval
                    if cid and obj:
                        m[cid] = obj
            return m

        s_map = get_map(s_top)
        t_map = get_map(t_top)

        # Merge source map into target map (only synced_cids if provided, or new entries)
        for cid, s_obj in s_map.items():
            if cid in HOME_PROTECTED_CHATS and is_target_home and cid in t_map:
                continue
            if synced_cids is not None and cid not in synced_cids and cid in t_map:
                continue
            t_map[cid] = rewrite_protobuf_bytes(s_obj, replacements)

        new_top = []
        for cid, obj in t_map.items():
            entry_bytes = serialize_fields([(1, 2, cid.encode('utf-8')), (2, 2, obj)])
            new_top.append((1, 2, entry_bytes))

        new_data = serialize_fields(new_top)
        tmp_pb = tgt_pb + '.tmp'
        with open(tmp_pb, 'wb') as f:
            f.write(new_data)
        shutil.move(tmp_pb, tgt_pb)
    except Exception as e:
        print(f"  [Proto Sync Warning] {e}")

def _write_sqlite_safe_to_zip(z, src_db_path, arcname, tmp_dir):
    """Uses sqlite3.backup() so open-IDE WAL changes are safely included in the zip."""
    tmp_copy = os.path.join(tmp_dir, os.path.basename(arcname))
    src_conn = sqlite3.connect(f'file:{src_db_path}?mode=ro', uri=True)
    dst_conn = sqlite3.connect(tmp_copy)
    try:
        src_conn.backup(dst_conn)
    finally:
        dst_conn.close()
        src_conn.close()
    z.write(tmp_copy, arcname)
    os.remove(tmp_copy)

# ----------------- EXPORT / BUNDLE -----------------
def export_bundle(antigravity_dir, output_zip_path=None, days=7):
    """Packages recently modified or all conversations into a portable sync zip."""
    if not output_zip_path:
        ts = datetime.datetime.now().strftime('%Y%m%d_%H%M%S')
        output_zip_path = os.path.join(os.path.expanduser('~'), f'Antigravity_Sync_Bundle_{ts}.zip')

    print(f"\n==================================================")
    print(f" Packaging Antigravity Sync Bundle")
    print(f" Source: {antigravity_dir}")
    print(f" Output: {output_zip_path}")
    print(f"==================================================")

    tmp_export_dir = os.path.join(antigravity_dir, 'temp_export_backup')
    os.makedirs(tmp_export_dir, exist_ok=True)

    db_path = os.path.join(antigravity_dir, 'conversation_summaries.db')
    conn = sqlite3.connect(f'file:{db_path}?mode=ro', uri=True)
    c = conn.cursor()
    c.execute("SELECT conversation_id, title, preview, step_count, last_modified_time FROM conversation_summaries")
    all_convs = c.fetchall()
    conn.close()

    try:
        with zipfile.ZipFile(output_zip_path, 'w', zipfile.ZIP_DEFLATED) as z:
            # Write DB (via sqlite backup to capture WAL) and proto
            _write_sqlite_safe_to_zip(z, db_path, 'conversation_summaries.db', tmp_export_dir)
            pb_path = os.path.join(antigravity_dir, 'agyhub_summaries_proto.pb')
            if os.path.exists(pb_path):
                z.write(pb_path, 'agyhub_summaries_proto.pb')

            count = 0
            for cid, title, prev, steps, lmt in all_convs:
                # Check conversation file
                db_cf = os.path.join(antigravity_dir, 'conversations', f'{cid}.db')
                if os.path.exists(db_cf):
                    _write_sqlite_safe_to_zip(z, db_cf, f'conversations/{cid}.db', tmp_export_dir)
                pb_cf = os.path.join(antigravity_dir, 'conversations', f'{cid}.pb')
                if os.path.exists(pb_cf):
                    z.write(pb_cf, f'conversations/{cid}.pb')

                # Check chapter titles
                ct = os.path.join(antigravity_dir, 'chapter_titles', f'{cid}.pb')
                if os.path.exists(ct):
                    z.write(ct, f'chapter_titles/{cid}.pb')

                # Check brain
                b_dir = os.path.join(antigravity_dir, 'brain', cid)
                if os.path.exists(b_dir):
                    for root, _, files in os.walk(b_dir):
                        for file in files:
                            fp = os.path.join(root, file)
                            rel = os.path.relpath(fp, antigravity_dir)
                            z.write(fp, rel)
                count += 1
    finally:
        shutil.rmtree(tmp_export_dir, ignore_errors=True)

    print(f"Successfully packaged {count} conversations into:")
    print(f" -> {output_zip_path}")
    return output_zip_path

def repair_workspace(target_antigravity_dir=None):
    """Repairs already-synced conversations in-place to match the local PC workspace."""
    if not target_antigravity_dir:
        target_antigravity_dir = HOME_ANTIGRAVITY

    is_target_home = (detect_target_env(target_antigravity_dir) == 'HOME')
    mode_label = 'HOME PC (Laragon)' if is_target_home else 'OFFICE PC (WAMP)'
    print(f"\n==================================================")
    print(f" Repairing Workspace Paths In-Place")
    print(f" Target: {target_antigravity_dir}")
    print(f" Mode:   {mode_label}")
    print(f"==================================================")

    replacements = get_workspace_replacements(is_target_home)
    target_ws_uri = HOME_WORKSPACE_URI_ALT if is_target_home else OFFICE_WORKSPACE_URI_ALT
    target_proj_id = HOME_PROJECT_ID if is_target_home else OFFICE_PROJECT_ID
    src_ws_needle = 'wamp64' if is_target_home else 'laragon'
    src_proj_needle = 'b3b223ed' if is_target_home else '30f67968'

    # 1. Repair conversation_summaries.db
    db_path = os.path.join(target_antigravity_dir, 'conversation_summaries.db')
    if os.path.exists(db_path):
        conn = sqlite3.connect(db_path)
        c = conn.cursor()
        c.execute("SELECT conversation_id, workspace_uris, project_id FROM conversation_summaries")
        db_fixed = 0
        for cid, ws_uris, proj_id in c.fetchall():
            new_ws = f'["{target_ws_uri}"]' if (ws_uris and src_ws_needle in ws_uris) else ws_uris
            new_proj = target_proj_id if (proj_id and src_proj_needle in proj_id) else proj_id
            if new_ws != ws_uris or new_proj != proj_id:
                c.execute(
                    "UPDATE conversation_summaries SET workspace_uris = ?, project_id = ? WHERE conversation_id = ?",
                    (new_ws, new_proj, cid),
                )
                db_fixed += 1
        if db_fixed:
            conn.commit()
            c.execute("PRAGMA wal_checkpoint(TRUNCATE);")
        conn.close()
        print(f"  [Summaries DB] Repaired {db_fixed} rows.")

    # 2. Repair agyhub_summaries_proto.pb
    proto_path = os.path.join(target_antigravity_dir, 'agyhub_summaries_proto.pb')
    if os.path.exists(proto_path):
        with open(proto_path, 'rb') as f:
            top = parse_fields_list(f.read())
        new_top = []
        proto_fixed = 0
        for fn, wt, val in top:
            if fn == 1 and wt == 2:
                entry = parse_fields_list(val)
                cid_bytes, obj = None, None
                for efn, ewt, eval in entry:
                    if efn == 1:
                        cid_bytes = eval
                    elif efn == 2:
                        obj = eval
                if cid_bytes and obj:
                    new_obj = rewrite_protobuf_bytes(obj, replacements)
                    if new_obj != obj:
                        proto_fixed += 1
                    val = serialize_fields([(1, 2, cid_bytes), (2, 2, new_obj)])
            new_top.append((fn, wt, val))
        if proto_fixed:
            tmp_pb = proto_path + '.tmp'
            with open(tmp_pb, 'wb') as f:
                f.write(serialize_fields(new_top))
            shutil.move(tmp_pb, proto_path)
        print(f"  [Summaries Proto] Repaired {proto_fixed} entries.")

    # 3. Repair conversations/*.db and *.pb
    conv_dir = os.path.join(target_antigravity_dir, 'conversations')
    conv_fixed = 0
    if os.path.exists(conv_dir):
        for db_f in glob.glob(os.path.join(conv_dir, '*.db')):
            if migrate_conversation_db(db_f, is_target_home):
                conv_fixed += 1
        for pb_f in glob.glob(os.path.join(conv_dir, '*.pb')):
            if migrate_conversation_pb(pb_f, is_target_home):
                conv_fixed += 1
    print(f"  [Conversations] Repaired {conv_fixed} conversation files.")
    print("Repair completed successfully!")

def import_bundle(zip_path, target_antigravity_dir=None):
    if not target_antigravity_dir:
        target_antigravity_dir = HOME_ANTIGRAVITY
    
    extract_tmp = os.path.join(target_antigravity_dir, 'temp_sync_extract')
    if os.path.exists(extract_tmp):
        shutil.rmtree(extract_tmp, ignore_errors=True)
    os.makedirs(extract_tmp, exist_ok=True)

    print(f"Extracting sync bundle {zip_path}...")
    with zipfile.ZipFile(zip_path, 'r') as z:
        z.extractall(extract_tmp)

    is_home = (detect_target_env(target_antigravity_dir) == 'HOME')
    res = sync_antigravity(extract_tmp, target_antigravity_dir, is_target_home=is_home)
    shutil.rmtree(extract_tmp, ignore_errors=True)
    return res

# ----------------- CLI INTERFACE -----------------
def main():
    import argparse
    parser = argparse.ArgumentParser(description="Antigravity Two-Way Chat Sync Engine")
    parser.add_argument('--sync-office-to-home', action='store_true', help="Sync from extracted office folder directly into Home PC")
    parser.add_argument('--office-folder', default=OFFICE_EXTRACTED_DEFAULT, help="Path to extracted office antigravity folder")
    parser.add_argument('--home-folder', default=HOME_ANTIGRAVITY, help="Path to home antigravity folder")
    parser.add_argument('--export-bundle', action='store_true', help="Export current conversations to a portable zip bundle")
    parser.add_argument('--import-bundle', type=str, help="Import and merge from a zip bundle")
    parser.add_argument('--output-zip', type=str, help="Output path for export bundle")
    parser.add_argument('--repair-workspace', action='store_true', help="Repair already-synced workspace paths in-place for the current PC")

    args = parser.parse_args()

    if args.sync_office_to_home:
        sync_antigravity(args.office_folder, args.home_folder, is_target_home=True)
    elif args.export_bundle:
        export_bundle(args.home_folder, args.output_zip)
    elif args.import_bundle:
        import_bundle(args.import_bundle, args.home_folder)
    elif args.repair_workspace:
        repair_workspace(args.home_folder)
    else:
        # Default interactive behavior
        print("=== Antigravity Two-Way Sync Tool ===")
        print("1. Sync Office Backup -> Home PC")
        print("2. Export Home Changes -> Sync Bundle Zip (to take to Office)")
        print("3. Import Sync Bundle Zip")
        choice = input("Select an option (1/2/3) [Default 1]: ").strip() or "1"
        if choice == "1":
            folder = input(f"Office folder [{OFFICE_EXTRACTED_DEFAULT}]: ").strip() or OFFICE_EXTRACTED_DEFAULT
            sync_antigravity(folder, HOME_ANTIGRAVITY, is_target_home=True)
        elif choice == "2":
            export_bundle(HOME_ANTIGRAVITY)
        elif choice == "3":
            zip_p = input("Enter path to bundle zip file: ").strip()
            if os.path.exists(zip_p):
                import_bundle(zip_p, HOME_ANTIGRAVITY)
            else:
                print("File not found!")

if __name__ == '__main__':
    main()
