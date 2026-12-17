#!/usr/bin/env python3
"""
Creates or updates a record of any SpiceCRM module from a local HTML file, embedding every local image the HTML
references as an inline data URI - so the image payload never passes through Claude.

- --module names the module, --body-field the field that receives the HTML. Every other field is passed with
  --set <field>=<value> (repeatable); the script knows no field names of its own. An existing record keeps every
  field not given.
- Every <img src="..."> whose src is a relative or absolute local file path is replaced with a
  data:<mime>;base64,... URI of that file. http(s) and data: sources are left untouched. Relative paths are
  resolved against the HTML file's folder.
- With --jpeg <quality> every PNG image is converted to JPEG first (macOS sips, else Pillow), which keeps the
  page small.
- --conflict-check sends the record's current date_modified so a concurrent edit is refused by the server.
- Connection: the environment variables SPICECRM_API (the REST base url of the system, ending in /api) and
  SPICECRM_TOKEN (an api key), or else the MCP server named with --mcp-server in ~/.claude.json, the entry of
  the current project folder (or a parent folder) first, then the user-level one. The server's url minus
  /common/ai/mcp is the API base, its headers (Authorization: Bearer <api key>) are reused.
- Prints only the record id, the embedded images, the given fields and the stored size - never the payload.

Usage:
  python3 -I upload_document.py --mcp-server <server> --module <module> --body-field <field> <record id> <body.html> \\
      --set <field>=<value> --set <field>=<value> --jpeg 60
  python3 -I upload_document.py ... --dry-run    # show what would be sent
"""
from __future__ import annotations
import argparse
import base64
import json
import mimetypes
import os
import re
import shutil
import subprocess
import sys
import tempfile
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

MCP_PATH = '/common/ai/mcp'
IMG_SRC = re.compile(r'(<img\b[^>]*?\bsrc\s*=\s*)(["\'])(.*?)\2', re.IGNORECASE | re.DOTALL)


def find_mcp_server(config: dict, name: str) -> dict | None:
    """the MCP server entry of that name, from the closest project folder upwards, else the user-level one"""
    projects = config.get('projects', {})
    for folder in [Path.cwd(), *Path.cwd().parents]:
        server = projects.get(str(folder), {}).get('mcpServers', {}).get(name)
        if server:
            return server
    return config.get('mcpServers', {}).get(name)


def load_connection(mcp_server: str | None) -> tuple[str, dict]:
    """the API base url and the request headers of the SpiceCRM system"""
    api = os.environ.get('SPICECRM_API')
    token = os.environ.get('SPICECRM_TOKEN')
    if api and token:
        return api.rstrip('/'), {'Authorization': f'Bearer {token}'}
    if not mcp_server:
        sys.exit('pass --mcp-server <name>, or set SPICECRM_API and SPICECRM_TOKEN')

    config = json.loads(Path('~/.claude.json').expanduser().read_text())
    server = find_mcp_server(config, mcp_server)
    if not server or not server.get('url'):
        sys.exit(f'no MCP server "{mcp_server}" with a url found in ~/.claude.json - set SPICECRM_API and SPICECRM_TOKEN')

    url = server['url'].rstrip('/')
    if url.endswith(MCP_PATH):
        url = url[:-len(MCP_PATH)]
    return url, dict(server.get('headers') or {})


def request(method: str, url: str, headers: dict, body: dict | None = None):
    """sends one JSON request and returns the decoded JSON answer"""
    data = json.dumps(body).encode() if body is not None else None
    req = urllib.request.Request(url, data=data, method=method, headers={
        **headers, 'Content-Type': 'application/json', 'Accept': 'application/json'})
    try:
        with urllib.request.urlopen(req, timeout=120) as res:
            raw = res.read()
            return json.loads(raw) if raw else None
    except urllib.error.HTTPError as e:
        raise RuntimeError(f'{method} {url} -> {e.code}: {e.read().decode(errors="replace")[:300]}') from None


def find_record(api: str, headers: dict, module: str, record_id: str) -> dict | None:
    """the id and date_modified of a record, None when it does not exist"""
    query = urllib.parse.urlencode({'retrieveFields': json.dumps({'id': record_id}), 'fields': 'id,date_modified'})
    try:
        return request('GET', f'{api}/module/{module}/find?{query}', headers)
    except RuntimeError as e:
        if '-> 404' in str(e):
            return None
        raise


def image_bytes(path: Path, jpeg_quality: int | None) -> tuple[bytes, str]:
    """the content and mime type of an image file, a PNG converted to JPEG when a quality is given"""
    mime = mimetypes.guess_type(path.name)[0] or 'application/octet-stream'
    if jpeg_quality is None or mime != 'image/png':
        return path.read_bytes(), mime

    with tempfile.TemporaryDirectory() as tmp:
        target = Path(tmp) / (path.stem + '.jpg')
        if shutil.which('sips'):
            subprocess.run(['sips', '-s', 'format', 'jpeg', '-s', 'formatOptions', str(jpeg_quality), str(path),
                            '--out', str(target)], check=True, capture_output=True)
        else:
            try:
                from PIL import Image
            except ImportError:
                sys.exit('--jpeg needs macOS sips or the Python package Pillow')
            Image.open(path).convert('RGB').save(target, 'JPEG', quality=jpeg_quality)
        return target.read_bytes(), 'image/jpeg'


def inline_images(html: str, base: Path, jpeg_quality: int | None) -> tuple[str, list[str]]:
    """the html with every local image source replaced by a data uri, and a line per embedded image"""
    embedded: list[str] = []

    def replace(match: re.Match) -> str:
        src = match.group(3).strip()
        if re.match(r'^(https?:|data:|//)', src, re.IGNORECASE):
            return match.group(0)
        path = Path(urllib.parse.unquote(src.removeprefix('file://'))).expanduser()
        path = path if path.is_absolute() else (base / path)
        if not path.is_file():
            sys.exit(f'image not found: {src} (looked for {path})')
        content, mime = image_bytes(path, jpeg_quality)
        embedded.append(f'{path.name} ({mime}, {len(content) // 1024} KB)')
        return f'{match.group(1)}{match.group(2)}data:{mime};base64,{base64.b64encode(content).decode()}{match.group(2)}'

    return IMG_SRC.sub(replace, html), embedded


def parse_fields(assignments: list[str]) -> dict:
    """the --set <field>=<value> assignments as a dict"""
    fields = {}
    for assignment in assignments:
        name, separator, value = assignment.partition('=')
        if not separator or not name.strip():
            sys.exit(f'--set needs <field>=<value>, got: {assignment}')
        fields[name.strip()] = value
    return fields


def main() -> None:
    parser = argparse.ArgumentParser(description='create or update a record from an HTML file with inline images')
    parser.add_argument('id', help='id (GUID) of the record; a new GUID creates the record')
    parser.add_argument('html', type=Path, help='HTML file with the body; local <img src> files are embedded')
    parser.add_argument('--module', required=True, help='module of the record, e.g. the one the user named')
    parser.add_argument('--body-field', required=True, help='field of the module that receives the HTML')
    parser.add_argument('--set', action='append', default=[], metavar='FIELD=VALUE', help='any other field (repeatable)')
    parser.add_argument('--jpeg', type=int, metavar='QUALITY', help='convert PNG images to JPEG with this quality (1-100)')
    parser.add_argument('--conflict-check', action='store_true', help='send date_modified so a concurrent change is refused')
    parser.add_argument('--dry-run', action='store_true', help='show what would be sent without saving')
    parser.add_argument('--mcp-server', help='name of the MCP server of the SpiceCRM system in ~/.claude.json')
    args = parser.parse_args()

    if not args.html.is_file():
        sys.exit(f'HTML file not found: {args.html}')

    html, embedded = inline_images(args.html.read_text(encoding='utf-8'), args.html.resolve().parent, args.jpeg)
    fields = parse_fields(args.set)
    fields[args.body_field] = html

    api, headers = load_connection(args.mcp_server)
    existing = find_record(api, headers, args.module, args.id)
    if existing and args.conflict_check:
        fields['date_modified'] = existing['date_modified']

    given = [k for k in fields if k != args.body_field]
    print(f'{"update" if existing else "create"} {args.module} {args.id}')
    for line in embedded:
        print(f'  embedded {line}')
    print(f'  fields: {", ".join(given) or "-"} + {args.body_field} ({len(html) // 1024} KB)')
    if args.dry_run:
        return

    saved = request('POST', f'{api}/module/{args.module}/{args.id}', headers, fields)
    if (saved.get(args.body_field) or '') != html:
        print(f'  note: the stored {args.body_field} differs from the sent one; check the record')
    stored = ', '.join(f'{k} "{saved.get(k)}"' for k in given if k != 'date_modified')
    print(f'  saved: {stored + ", " if stored else ""}date_modified {saved.get("date_modified")}')


if __name__ == '__main__':
    main()
