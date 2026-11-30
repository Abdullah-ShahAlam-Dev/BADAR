import os, re

for root, dirs, files in os.walk('Modules/Procurement'):
    for f in files:
        if f.endswith('.php'):
            path = os.path.join(root, f)
            content = open(path, encoding='utf-8', errors='ignore').read()
            for line_no, line in enumerate(content.splitlines(), 1):
                if re.search(r"status\s*['\"]?\s*=>?\s*['\"]approved['\"]|status\s*=\s*['\"]approved['\"]", line):
                    print(f"{path}:{line_no}: {line.strip()}")
