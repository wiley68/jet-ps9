#!/usr/bin/env bash
set -euo pipefail

if [[ $# != 2 || ! -d "$2" ]]; then
    echo 'Usage: bash tests/visual-browser-fixtures.sh <extracted PrestaShop 9.2.1 release> <existing temporary output directory>' >&2
    exit 1
fi

release=$1
export JET_VISUAL_HTML_DIR=$2
php_cli=${JET_TEST_PHP:-php}
"$php_cli" tests/admin-alignment.php "$release"
"$php_cli" tests/visual-buttons.php "$release"
"$php_cli" tests/checkout-ccc.php "$release"

module="$JET_VISUAL_HTML_DIR/modules/creditjet"
mkdir -p "$module"
cp -R css js views "$module/"
cp tests/visual-preview.js "$JET_VISUAL_HTML_DIR/"
cp "$release/admin/themes/new-theme/public/theme.css" "$JET_VISUAL_HTML_DIR/admin-theme.css"
cp "$release/js/jquery/jquery-3.7.1.min.js" "$JET_VISUAL_HTML_DIR/jquery.js"

python3 - "$JET_VISUAL_HTML_DIR" <<'PY'
from pathlib import Path
import sys

directory = Path(sys.argv[1])
head = """<!doctype html><meta charset="utf-8">
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; script-src file: 'unsafe-inline'; style-src file: 'unsafe-inline'; img-src file: data:; font-src file: data:">
"""
assertions = '<script src="visual-preview.js"></script>\n'
for name in ['visual', 'functional', 'filters']:
    page = directory / (name + '.html')
    page.write_text(head + '<link rel="stylesheet" href="admin-theme.css">\n<style>body { padding-top: 4rem; }</style>\n'
                    + page.read_text() + assertions)

for name in ['product', 'cart']:
    markup = (directory / (name + '.html')).read_text()
    fixture = '<script src="jquery.js"></script>\n<script>\n' + f'''
    window.jetVisualFixture = {{page: '{name}', requests: []}};
    window.prestashop = {{urls: {{base_url: 'https://fixture.invalid/'}}, on() {{}}}};
    jQuery.ajax = (request) => window.jetVisualFixture.requests.push(request.data);
    </script>
    '''
    for ccc in [False, True]:
        mode = 'ccc' if ccc else 'individual'
        links = f'<link rel="stylesheet" href="{name}-ccc.css">\n' if ccc else (
            f'<link rel="stylesheet" href="modules/creditjet/css/creditjet_{name}.css">\n'
            '<link rel="stylesheet" href="modules/creditjet/css/creditjet_wide_button.css">\n'
        )
        scripts = f'<script src="{name}-ccc.js"></script>\n' if ccc else (
            '<script src="modules/creditjet/js/creditjet_basket.js"></script>\n'
            f'<script src="modules/creditjet/js/creditjet_{name}.js"></script>\n'
        )
        (directory / f'{name}-{mode}.html').write_text(head + links + markup + fixture + scripts + assertions)
PY
