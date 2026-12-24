#!/usr/bin/env python3
"""小左爱装机 · 站点源码静态自检。

无需 PHP 解释器，逐字符状态机解析 PHP（字符串 / 注释 / heredoc / PHP-HTML 切换 / 括号配对），
并调用 node --check 校验独立 JS 与可提取的内嵌 JS 片段，另做 CSS 括号、函数与常量查重、
require_once 路径、静态资源引用与 hidden 属性冲突检查。

用法：
    python tools/check.py            # 检查默认 src/
    python tools/check.py path/...   # 检查指定文件或目录
"""

from __future__ import annotations

import os
import re
import subprocess
import sys
import tempfile
from collections import defaultdict
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
DEFAULT_SRC = ROOT / 'src'
SKIP_DIRS = {'avatars', 'cache', 'node_modules', '.git'}
ALLOWED_LOG_TYPES = {'功能', '性能', '修复', '基础', '视觉', '内容'}
PAIRS = {'(': ')', '[': ']', '{': '}'}


def iter_files(targets: list[str]) -> list[Path]:
    paths: list[Path] = []
    for raw in targets or [str(DEFAULT_SRC)]:
        p = Path(raw)
        if not p.is_absolute():
            p = (Path.cwd() / p).resolve()
        if p.is_file():
            paths.append(p)
        elif p.is_dir():
            for f in sorted(p.rglob('*')):
                if not f.is_file():
                    continue
                if any(part in SKIP_DIRS for part in f.relative_to(p).parts):
                    continue
                if f.suffix.lower() in {'.php', '.js', '.css', '.md'}:
                    paths.append(f)
    return paths


def php_check(text: str) -> str | None:
    """返回第一条错误描述，或 None。"""
    stack: list[str] = []
    i, n, state, heredoc = 0, len(text), 'html', None
    while i < n:
        c = text[i]
        if state == 'html':
            if text.startswith('<?php', i):
                state, i = 'php', i + 5
                continue
            if text.startswith('<?=', i):
                state, i = 'php', i + 3
                continue
            i += 1
            continue

        # --- PHP 模式 ---
        if text.startswith('?>', i):
            if stack:
                return f'unclosed {("".join(stack))} before ?>'
            state, i, heredoc = 'html', i + 2, None
            continue
        if heredoc is not None:
            hm = re.match(re.escape(heredoc[:-1]) + r';?[ \t]*\r?\n', text[i:])
            if hm:
                i += hm.end()
                heredoc = None
            else:
                i += 1
            continue
        if c == '/' and i + 1 < n and text[i + 1] == '/':
            j = text.find('\n', i)
            i = n if j < 0 else j + 1
            continue
        if c == '#':
            j = text.find('\n', i)
            i = n if j < 0 else j + 1
            continue
        if c == '/' and i + 1 < n and text[i + 1] == '*':
            j = text.find('*/', i + 2)
            i = n if j < 0 else j + 2
            continue
        if c in ("'", '"'):
            quote = c
            i += 1
            while i < n:
                if text[i] == '\\':
                    i += 2
                    continue
                if text[i] == quote:
                    i += 1
                    break
                i += 1
            continue
        if text.startswith('<<<', i):
            m = re.match(r"<<<'?([A-Za-z_][A-Za-z0-9_]*)'?[ \t]*\r?\n", text[i:])
            if m:
                heredoc = m.group(1) + '\n'
                i += m.end()
                continue
        if c in PAIRS:
            stack.append(c)
            i += 1
            continue
        if c in ')]}':
            if not stack:
                return f'extra {c}'
            if PAIRS[stack.pop()] != c:
                return f'mismatch {c}'
            i += 1
            continue
        i += 1

    if stack:
        return f'unclosed {"".join(stack)}'
    return None


def run_node_check(code: str) -> tuple[bool, str]:
    with tempfile.NamedTemporaryFile('w', suffix='.js', delete=False, encoding='utf-8') as f:
        f.write(code)
        tmp = f.name
    try:
        r = subprocess.run(['node', '--check', tmp], capture_output=True, text=True)
        if r.returncode:
            line = (r.stderr.strip().splitlines() or ['syntax error'])[0]
            return False, line
        return True, ''
    finally:
        os.unlink(tmp)


PHP_CONCAT = re.compile(r"'?\s*\.\s*(?:'|\$|[A-Za-z_]|json_encode)")


def php_inline_js(text: str) -> tuple[list[str], int]:
    """提取可独立解析的 <script> 内嵌 JS；跳过含 PHP 插值或字符串拼接的片段。"""
    out: list[str] = []
    skipped = 0
    for block in re.findall(r'<script(?:\s[^>]*)?>([\s\S]*?)</script>', text):
        if '<?' in block or '{$' in block or PHP_CONCAT.search(block):
            skipped += 1
            continue
        cand = block.replace("\\'", "'") if ("\\'" in block and "'" in block) else block
        out.append(cand)
    # PHP 单引号字符串内拼出来的 JS 语句（如 $x = '<script>...'; 里的事件绑定）
    for block in re.findall(r"=\s*'<script[^>]*>([\s\S]*?)</script>'", text):
        cand = block.replace("\\'", "'")
        if '<?' in cand or '{$' in cand or PHP_CONCAT.search(cand):
            skipped += 1
            continue
        out.append(cand)
    return out, skipped


def main() -> int:
    files = iter_files(sys.argv[1:])
    errors: list[str] = []
    warnings: list[str] = []
    funcs: dict[str, list[str]] = defaultdict(list)
    consts: dict[str, list[str]] = defaultdict(list)
    requires: list[tuple[str, str]] = []
    php_files: list[Path] = []
    js_checked = 0
    js_skipped = 0

    for p in files:
        rel = p.relative_to(ROOT).as_posix() if p.is_relative_to(ROOT) else p.as_posix()
        try:
            text = p.read_text(encoding='utf-8')
        except UnicodeDecodeError:
            warnings.append(f'{rel}: 非 UTF-8 编码，跳过')
            continue

        if p.suffix.lower() == '.php':
            php_files.append(p)
            err = php_check(text)
            if err:
                errors.append(f'PHP {rel}: {err}')
            for m in re.finditer(r'^\s*function\s+([A-Za-z_]\w*)\s*\(', text, re.M):
                funcs[m.group(1)].append(rel)
            for m in re.finditer(r'^\s*const\s+([A-Za-z_]\w*)\s*=', text, re.M):
                consts[m.group(1)].append(rel)
            for m in re.finditer(r'require_once\s+__DIR__\s*\.\s*\'([^\']+)\'', text):
                requires.append((rel, m.group(1)))
            blocks, skipped = php_inline_js(text)
            js_skipped += skipped
            for block in blocks:
                ok, msg = run_node_check(block)
                js_checked += 1
                if not ok:
                    errors.append(f'JS {rel} <script>: {msg}')

        elif p.suffix.lower() == '.js':
            ok, msg = run_node_check(text)
            js_checked += 1
            if not ok:
                errors.append(f'JS {rel}: {msg}')

        elif p.suffix.lower() == '.css':
            if text.count('{') != text.count('}'):
                warnings.append(f'CSS {rel}: 花括号 {text.count("{")} / {text.count("}")} 不平衡')

        elif p.suffix.lower() == '.md' and p.name == 'site-log.md':
            for line in text.splitlines():
                if not line.startswith('## '):
                    continue
                head = line[3:]
                if not re.match(r'^\d{4}-\d{2}-\d{2}\s*·\s*[\u4e00-\u9fa5]+\s*·', head):
                    errors.append(f'LOG {rel}: 条目格式异常 "{head[:40]}"')
                    continue
                typ = head.split('·')[1].strip()
                if typ not in ALLOWED_LOG_TYPES:
                    errors.append(f'LOG {rel}: 未知类型 "{typ}"')

    for name, where in funcs.items():
        if len(where) > 1:
            errors.append(f'DUP function {name}: {", ".join(where)}')
    for name, where in consts.items():
        if len(where) > 1:
            errors.append(f'DUP const {name}: {", ".join(where)}')

    for rel, inc in requires:
        target = (Path(rel).parent / inc.lstrip('/')).resolve()
        if not target.is_file():
            errors.append(f'REQUIRE {rel}: 找不到 {inc}')

    # hidden 属性与 CSS display 冲突（提示级，避免误报）
    css_all = '\n'.join(p.read_text(encoding='utf-8') for p in files if p.suffix.lower() == '.css')
    has_hidden_guard = '[hidden]' in css_all
    for p in php_files:
        text = p.read_text(encoding='utf-8')
        for m in re.finditer(r'<([\w-]+)[^>]*\shidden(?:\s|>)', text):
            tag = m.group(1)
            if not has_hidden_guard and re.search(rf'(?:^|\n)\s*{re.escape(tag)}[^{{]*\{{[^}}]*display\s*:', css_all):
                warnings.append(f'HIDDEN {p.name}: <{tag} hidden> 可能被 CSS display 覆盖')

    print(f'扫描 {len(files)} 个文件（PHP {len(php_files)}，JS {js_checked} 段，跳过含 PHP 插值的 JS {js_skipped} 段）')
    for w in warnings:
        print('WARN', w)
    for e in errors:
        print('FAIL', e)
    if errors:
        print(f'{len(errors)} 个错误')
        return 1
    print('OK')
    return 0


if __name__ == '__main__':
    raise SystemExit(main())
