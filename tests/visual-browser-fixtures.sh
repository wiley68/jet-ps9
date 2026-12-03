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
"$php_cli" tests/front-office-visual.php "$release"
"$php_cli" tests/checkout-ccc.php "$release"

module="$JET_VISUAL_HTML_DIR/modules/creditjet"
mkdir -p "$module"
cp -R css js views "$module/"
cp tests/visual-preview.js tests/front-office-visual.js "$JET_VISUAL_HTML_DIR/"
woo=../jet-woo
mkdir -p "$JET_VISUAL_HTML_DIR/woo/css" "$JET_VISUAL_HTML_DIR/woo/fonts"
cp -R "$woo/images" "$JET_VISUAL_HTML_DIR/woo/"
cp "$woo"/fonts/RobotoCondensed* "$JET_VISUAL_HTML_DIR/woo/fonts/"
cp "$woo"/css/jetcredit_{product,cart,checkout}.css "$JET_VISUAL_HTML_DIR/woo/css/"
sed 's@/wp-content/plugins/jetcredit/fonts/@../fonts/@g' "$woo/css/jetcredit_fonts.css" \
    > "$JET_VISUAL_HTML_DIR/woo/css/jetcredit_fonts.css"
mkdir -p "$JET_VISUAL_HTML_DIR/cache"
mv "$JET_VISUAL_HTML_DIR/"*-ccc.css "$JET_VISUAL_HTML_DIR/cache/"
cp "$release/admin/themes/new-theme/public/theme.css" "$JET_VISUAL_HTML_DIR/admin-theme.css"
cp "$release/js/jquery/jquery-3.7.1.min.js" "$JET_VISUAL_HTML_DIR/jquery.js"

python3 - "$JET_VISUAL_HTML_DIR" <<'PY'
from pathlib import Path
import sys

directory = Path(sys.argv[1])
head = """<!doctype html><meta charset="utf-8">
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; form-action 'none'; script-src file: 'unsafe-inline'; style-src file: 'unsafe-inline'; img-src file: data:; font-src file: data:">
"""
assertions = '<script src="visual-preview.js"></script>\n'
for name in ['visual', 'functional', 'filters', 'configuration-errors']:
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
        links = f'<link rel="stylesheet" href="cache/{name}-ccc.css">\n' if ccc else (
            f'<link rel="stylesheet" href="modules/creditjet/css/creditjet_financing.css">\n'
            '<link rel="stylesheet" href="modules/creditjet/css/creditjet_wide_button.css">\n'
        )
        scripts = f'<script src="{name}-ccc.js"></script>\n' if ccc else (
            '<script src="modules/creditjet/js/creditjet_front.js"></script>\n'
            f'<script src="modules/creditjet/js/creditjet_{name}.js"></script>\n'
        )
        (directory / f'{name}-{mode}.html').write_text(head + links + markup + fixture + scripts + assertions)

viewport = '<meta name="viewport" content="width=device-width, initial-scale=1">\n'
theme = ('<style>body{margin:0 auto;padding:0 12px;width:min(100%, 1124px);box-sizing:border-box;font:16px sans-serif}'
         '*,*::before,*::after{box-sizing:border-box} table{border-collapse:collapse} [hidden]{display:none!important}</style>\n')
jquery = '<script src="jquery.js"></script>\n'
for page, modes in [('product', ('standard', 'wide')), ('cart', ('standard', 'wide')), ('checkout', ('',))]:
    quotes = (directory / (page + '-quotes.json')).read_text()
    for mode in modes:
        name = '-'.join(part for part in (page, mode, 'front') if part)
        target = directory / (name + '.html')
        for reference in (False, True):
            source = directory / ('woo-' + name + '.html') if reference else target
            markup = source.read_text()
            fixture = '<script>window.jetFrontFixture = {' + (
                f'page:"{page}",mode:"{mode}",reference:{str(reference).lower()},quotes:{quotes}'
                + '};</script>\n<script src="front-office-visual.js"></script>\n'
            )
            if reference:
                links = f'<link rel="stylesheet" href="woo/css/jetcredit_{page}.css">\n'
                source.write_text(head + viewport + theme + links + markup + jquery + fixture)
                continue
            for bundle in ('individual', 'ccc'):
                style = 'creditjet_checkout' if page == 'checkout' else 'creditjet_wide_button'
                script = 'checkout_payment' if page == 'checkout' else page
                links = f'<link rel="stylesheet" href="cache/{page}-ccc.css">\n' if bundle == 'ccc' else (
                    '<link rel="stylesheet" href="modules/creditjet/css/creditjet_financing.css">\n'
                    f'<link rel="stylesheet" href="modules/creditjet/css/{style}.css">\n'
                )
                scripts = f'<script src="{page}-ccc.js"></script>\n' if bundle == 'ccc' else (
                    '<script src="modules/creditjet/js/creditjet_front.js"></script>\n'
                    f'<script src="modules/creditjet/js/creditjet_{script}.js"></script>\n'
                )
                (directory / f'{name}-{bundle}.html').write_text(head + viewport + theme + links + markup + jquery + fixture + scripts)
PY
