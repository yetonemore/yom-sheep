#!/usr/bin/env bash
# Reproducible, PHP-Scoper-isolated release ZIP for Yet One More SheeP.
#
#   ./bin/build-plugin-zip.sh
#
# Stages plugin/yet-one-more-sheep (no vendor), installs the locked production
# dependencies, records original third-party names, strips non-runtime
# files, prefixes all six packages into YomSheep\Vendor with PHP-Scoper
# 0.18+, regenerates the authoritative classmap, and zips with sorted
# paths and a fixed SOURCE_DATE_EPOCH.
#
# bin/scoper.inc.php stays in the repository. It is not copied into the ZIP.
set -euo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PLUGIN_SRC="$REPO_ROOT/plugin/yet-one-more-sheep"
DIST_DIR="$REPO_ROOT/dist"
STAGE_DIR="$DIST_DIR/stage"
PLUGIN_SLUG="yet-one-more-sheep"
STAGE_PLUGIN="$STAGE_DIR/$PLUGIN_SLUG"
ZIP_PATH="$DIST_DIR/$PLUGIN_SLUG.zip"
CACHE_DIR="${YOM_SHEEP_BUILD_CACHE:-/tmp/yom-sheep-build-cache}"
SCOPER_VERSION="0.18.20"
SCOPER_PHAR="$CACHE_DIR/php-scoper-${SCOPER_VERSION}.phar"
SCOPED_VENDOR="$STAGE_DIR/scoped-vendor"
# Fixed timestamp for reproducible archives (2026-08-12T00:00:00Z).
export SOURCE_DATE_EPOCH="${SOURCE_DATE_EPOCH:-1786521600}"
export TZ=UTC
export COMPOSER_NO_INTERACTION=1

# Mount both the repository and cache so PHP can resolve container build paths.
run_build_php() {
  if [[ -n "${PHP_BIN:-}" ]]; then
    "$PHP_BIN" "$@"
    return
  fi
  local -a docker_env=()
  if [[ -n "${YOM_SHEEP_SCOPE_VENDOR:-}" ]]; then
    docker_env+=( -e YOM_SHEEP_SCOPE_VENDOR )
  fi
  docker run --rm \
    --user "$(id -u):$(id -g)" \
    "${docker_env[@]}" \
    -v "$REPO_ROOT":/work \
    -v "$CACHE_DIR":/cache \
    -w /work \
    php:8.2-cli \
    php "$@"
}

echo "==> Staging plugin from: $PLUGIN_SRC"
if [[ ! -f "$PLUGIN_SRC/yet-one-more-sheep.php" ]]; then
  echo "ERROR: plugin bootstrap not found" >&2
  exit 1
fi
if [[ ! -f "$PLUGIN_SRC/composer.lock" ]]; then
  echo "ERROR: plugin composer.lock not found" >&2
  exit 1
fi

mkdir -p "$CACHE_DIR" "$DIST_DIR"
if [ -d "$STAGE_DIR" ] && ! rm -rf "$STAGE_DIR" 2>/dev/null; then
  docker run --rm -v "$DIST_DIR":/stage busybox chown -R "$(id -u):$(id -g)" /stage
  rm -rf "$STAGE_DIR"
fi
rm -f "$ZIP_PATH"
mkdir -p "$STAGE_PLUGIN"

rsync -a \
  --exclude 'vendor/' \
  --exclude '.git/' \
  --exclude 'tests/' \
  --exclude '.DS_Store' \
  --exclude 'nyu-sfs.*' \
  "$PLUGIN_SRC/" "$STAGE_PLUGIN/"

echo "==> composer install (prod, locked) via Docker composer:2"
mkdir -p "$CACHE_DIR/composer"
docker run --rm \
  --user "$(id -u):$(id -g)" \
  -e COMPOSER_CACHE_DIR=/cache \
  -e COMPOSER_NO_INTERACTION=1 \
  -v "$CACHE_DIR/composer":/cache \
  -v "$STAGE_PLUGIN":/app \
  -w /app \
  composer:2 \
  install --no-dev --prefer-dist --optimize-autoloader --no-interaction --ignore-platform-req=ext-gd

if [[ ! -f "$STAGE_PLUGIN/vendor/autoload.php" ]]; then
  echo "ERROR: vendor/autoload.php missing after composer install" >&2
  exit 1
fi

# Sanity: bootstrap must not load site-root vendor via ABSPATH.
if grep -nE "file_exists\s*\(\s*ABSPATH\s*\.\s*['\"]vendor/" "$STAGE_PLUGIN/yet-one-more-sheep.php" >/dev/null 2>&1; then
  echo "ERROR: bootstrap still loads site-root vendor via ABSPATH" >&2
  exit 1
fi

echo "==> Stripping non-runtime vendor files before scoping"
vendor="$STAGE_PLUGIN/vendor"
rm -rf \
  "$vendor/maennchen/zipstream-php/test" \
  "$vendor/maennchen/zipstream-php/guides" \
  "$vendor/maennchen/zipstream-php/.github"
rm -f \
  "$vendor/maennchen/zipstream-php/phpunit.xml.dist" \
  "$vendor/maennchen/zipstream-php/psalm.xml" \
  "$vendor/maennchen/zipstream-php/phpdoc.dist.xml" \
  "$vendor/maennchen/zipstream-php/results.sarif" \
  "$vendor/markbaker/matrix/buildPhar.php" \
  "$vendor/markbaker/matrix/infection.json.dist" \
  "$vendor/markbaker/matrix/phpstan.neon" \
  "$vendor/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/Renderer/PHP Charting Libraries.txt" \
  "$vendor/composer/pcre/extension.neon" \
  "$vendor/phpoffice/phpspreadsheet/CONTRIBUTING.md" \
  "$vendor/phpoffice/phpspreadsheet/CHANGELOG.md" \
  "$vendor/composer/pcre/CHANGELOG.md" \
  "$vendor/maennchen/zipstream-php/CHANGELOG.md" \
  "$vendor/maennchen/zipstream-php/CONTRIBUTING.md" \
  "$vendor/markbaker/complex/CHANGELOG.md" \
  "$vendor/markbaker/complex/CONTRIBUTING.md" \
  "$vendor/markbaker/matrix/CHANGELOG.md" \
  "$vendor/markbaker/matrix/CONTRIBUTING.md" \
  "$vendor/psr/simple-cache/CHANGELOG.md" \
  "$vendor/psr/simple-cache/CONTRIBUTING.md"
# markbaker/*/examples and zipstream-php dotfiles are not runtime code.
if [[ -d "$vendor/markbaker" ]]; then
  find "$vendor/markbaker" -mindepth 2 -maxdepth 2 -type d -name examples -prune -exec rm -rf {} +
fi
if [[ -d "$vendor/maennchen/zipstream-php" ]]; then
  find "$vendor/maennchen/zipstream-php" -mindepth 1 -maxdepth 1 -name '.*' -exec rm -rf {} +
fi
rm -f \
  "$vendor/maennchen/zipstream-php/.gitignore" \
  "$vendor/maennchen/zipstream-php/.gitattributes" \
  "$vendor/maennchen/zipstream-php/.editorconfig" \
  "$vendor/maennchen/zipstream-php/.php-cs-fixer.dist.php" \
  "$vendor/maennchen/zipstream-php/.tool-versions" \
  "$vendor/psr/simple-cache/.editorconfig"
# vendor/<org>/<package>/{test,tests,samples,docs,unitTests,.github}
find "$vendor" -mindepth 3 -maxdepth 3 -type d \
  \( -name test -o -name tests -o -name samples -o -name docs -o -name unitTests -o -name .github \) \
  -prune -exec rm -rf {} +

echo "==> Writing third-party license inventory (original package names)"
LICENSE_DIR="$STAGE_PLUGIN/third-party-licenses"
mkdir -p "$LICENSE_DIR"
copy_license() {
  local src="$1" dest="$2"
  if [[ -f "$src" ]]; then
    cp "$src" "$LICENSE_DIR/$dest"
  else
    echo "ERROR: missing upstream license: $src" >&2
    exit 1
  fi
}
copy_license "$vendor/phpoffice/phpspreadsheet/LICENSE" "phpoffice-phpspreadsheet.LICENSE"
copy_license "$vendor/composer/pcre/LICENSE" "composer-pcre.LICENSE"
copy_license "$vendor/maennchen/zipstream-php/LICENSE" "maennchen-zipstream-php.LICENSE"
copy_license "$vendor/markbaker/complex/license.md" "markbaker-complex.license.md"
copy_license "$vendor/markbaker/matrix/license.md" "markbaker-matrix.license.md"
copy_license "$vendor/psr/simple-cache/LICENSE.md" "psr-simple-cache.LICENSE.md"

run_build_php -r '
$installed = json_decode(file_get_contents($argv[1]), true);
$packages = isset($installed["packages"]) ? $installed["packages"] : $installed;
$lines = ["Third-party components bundled with Yet One More SheeP", str_repeat("=", 55), ""];
$names = [];
foreach ($packages as $p) {
    if (!is_array($p) || !isset($p["name"])) { continue; }
    $license = isset($p["license"]) ? (is_array($p["license"]) ? implode(", ", $p["license"]) : (string) $p["license"]) : "unknown";
    $version = isset($p["version"]) ? $p["version"] : "?";
    $lines[] = sprintf("%s %s - %s", $p["name"], $version, $license);
    $names[] = $p["name"];
}
sort($names);
$expected = [
    "composer/pcre",
    "maennchen/zipstream-php",
    "markbaker/complex",
    "markbaker/matrix",
    "phpoffice/phpspreadsheet",
    "psr/simple-cache",
];
if ($names !== $expected) {
    fwrite(STDERR, "ERROR: installed packages are not the six locked runtime packages\n");
    fwrite(STDERR, "got: " . implode(", ", $names) . "\n");
    exit(1);
}
file_put_contents($argv[2], implode("\n", $lines) . "\n");
' "/work/dist/stage/$PLUGIN_SLUG/vendor/composer/installed.json" "/work/dist/stage/$PLUGIN_SLUG/third-party-licenses/DEPENDENCIES.txt"

if [[ ! -f "$SCOPER_PHAR" ]]; then
  echo "==> Downloading PHP-Scoper $SCOPER_VERSION"
  curl -fsSL -o "$SCOPER_PHAR.partial" \
    "https://github.com/humbug/php-scoper/releases/download/${SCOPER_VERSION}/php-scoper.phar"
  mv "$SCOPER_PHAR.partial" "$SCOPER_PHAR"
fi

SCOPER_VERSION_LINE="$(run_build_php "/cache/php-scoper-${SCOPER_VERSION}.phar" --version 2>/dev/null | head -n 1)"
echo "==> PHP-Scoper $SCOPER_VERSION_LINE"
case "$SCOPER_VERSION_LINE" in
  *"0.18."*) ;;
  *)
    echo "ERROR: PHP-Scoper 0.18.x is required" >&2
    exit 1
    ;;
esac

rm -rf "$SCOPED_VENDOR"
YOM_SHEEP_SCOPE_VENDOR="/work/dist/stage/$PLUGIN_SLUG/vendor" \
  run_build_php -d memory_limit=1G "/cache/php-scoper-${SCOPER_VERSION}.phar" add-prefix \
    --config="/work/bin/scoper.inc.php" \
    --output-dir="/work/dist/stage/scoped-vendor" \
    --force \
    --no-interaction

if [[ ! -d "$SCOPED_VENDOR/phpoffice/phpspreadsheet" ]]; then
  echo "ERROR: scoped vendor is missing phpspreadsheet (output layout unexpected)" >&2
  exit 1
fi

# Replace package trees with the prefixed copies. Leave Composer's generated
# autoload files in place until dump-autoload rewrites them against the
# scoped class names.
rm -rf \
  "$vendor/composer/pcre" \
  "$vendor/maennchen/zipstream-php" \
  "$vendor/markbaker" \
  "$vendor/phpoffice" \
  "$vendor/psr"
cp -a "$SCOPED_VENDOR/." "$vendor/"
rm -rf "$SCOPED_VENDOR"

# Composer skips classmap entries whose namespace does not match the PSR-4
# prefix recorded at install time. Point those prefixes at YomSheep\Vendor
# before regenerating the authoritative classmap. Package names stay original.
echo "==> Retargeting installed.json autoload prefixes"
run_build_php -r '
$prefix = "YomSheep\\Vendor\\";
$data = json_decode(file_get_contents($argv[1]), true);
if (!is_array($data) || !isset($data["packages"]) || !is_array($data["packages"])) {
    fwrite(STDERR, "ERROR: installed.json has no packages list\n");
    exit(1);
}
foreach ($data["packages"] as &$package) {
    foreach (array("autoload", "autoload-dev") as $section) {
        if (!isset($package[$section]) || !is_array($package[$section])) {
            continue;
        }
        foreach (array("psr-4", "psr-0") as $kind) {
            if (!isset($package[$section][$kind]) || !is_array($package[$section][$kind])) {
                continue;
            }
            $rewritten = array();
            foreach ($package[$section][$kind] as $namespace => $path) {
                $namespace = ltrim((string) $namespace, "\\");
                if (!str_starts_with($namespace, $prefix)) {
                    $namespace = $prefix . $namespace;
                }
                $rewritten[$namespace] = $path;
            }
            $package[$section][$kind] = $rewritten;
        }
    }
}
unset($package);
$json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
if (!is_string($json)) {
    fwrite(STDERR, "ERROR: could not encode installed.json\n");
    exit(1);
}
file_put_contents($argv[1], $json . "\n");
' "/work/dist/stage/$PLUGIN_SLUG/vendor/composer/installed.json"

echo "==> composer dump-autoload (classmap-authoritative, scoped vendor)"
docker run --rm \
  --user "$(id -u):$(id -g)" \
  -e COMPOSER_CACHE_DIR=/cache \
  -e COMPOSER_NO_INTERACTION=1 \
  -v "$CACHE_DIR/composer":/cache \
  -v "$STAGE_PLUGIN":/app \
  -w /app \
  composer:2 \
  dump-autoload --no-dev --optimize --classmap-authoritative --no-interaction

echo "==> Removing nested Composer manifests from vendor"
find "$STAGE_PLUGIN/vendor" -type f \( -name 'composer.json' -o -name 'composer.lock' \) -delete
if [[ ! -f "$STAGE_PLUGIN/composer.json" ]]; then
  echo "ERROR: release tree is missing composer.json" >&2
  exit 1
fi
if [[ ! -f "$STAGE_PLUGIN/composer.lock" ]]; then
  echo "ERROR: release tree is missing composer.lock" >&2
  exit 1
fi

echo "==> Normalizing timestamps for reproducibility"
find "$STAGE_DIR" -exec touch -h -d "@$SOURCE_DATE_EPOCH" {} +

echo "==> Validating filesystem-safe paths"
python3 - "$STAGE_PLUGIN" <<'PY'
import os
import re
import sys

root = os.path.abspath(sys.argv[1])
reserved = {"CON", "PRN", "AUX", "NUL"}
reserved.update(f"COM{i}" for i in range(1, 10))
reserved.update(f"LPT{i}" for i in range(1, 10))
allowed = re.compile(r"^[A-Za-z0-9._/-]+$")
errors = []
paths = []


def check(rel):
    if rel in ("", "."):
        return
    rel = rel.replace("\\", "/")
    paths.append(rel)
    if re.search(r"\s", rel):
        errors.append(f"whitespace: {rel}")
    if not allowed.fullmatch(rel):
        errors.append(f"disallowed character: {rel}")
    for seg in rel.split("/"):
        if seg in ("", ".", ".."):
            errors.append(f"empty or relative segment: {rel}")
            continue
        if seg.endswith(".") or seg.endswith(" ") or seg.endswith("\t"):
            errors.append(f"segment ends with dot or space: {rel}")
        stem = seg.split(".", 1)[0].upper()
        if seg.upper() in reserved or stem in reserved:
            errors.append(f"windows reserved name: {rel}")


for dirpath, dirnames, filenames in os.walk(root):
    rel_dir = os.path.relpath(dirpath, root).replace(os.sep, "/")
    if rel_dir != ".":
        check(rel_dir)
    for name in filenames:
        check(name if rel_dir == "." else rel_dir + "/" + name)

folded = {}
for rel in paths:
    folded.setdefault(rel.lower(), []).append(rel)
for key in sorted(folded):
    group = folded[key]
    if len(set(group)) > 1:
        errors.append("case collision: " + " | ".join(sorted(set(group))))

if errors:
    print("ERROR: filesystem-incompatible paths:", file=sys.stderr)
    for err in errors:
        print("  " + err, file=sys.stderr)
    sys.exit(1)
print(f"filesystem paths ok ({len(paths)} entries)")
PY

echo "==> Creating ZIP (deterministic order, no extra attributes)"
if command -v zip >/dev/null 2>&1; then
  ( cd "$STAGE_DIR" && find "$PLUGIN_SLUG" -print | LC_ALL=C sort | zip -q -X -y -r "$ZIP_PATH" -@ )
else
  python3 - <<PY
import os, time, zipfile
stage = r"$STAGE_DIR"
out = r"$ZIP_PATH"
root = r"$PLUGIN_SLUG"
date_time = time.gmtime(int(os.environ.get("SOURCE_DATE_EPOCH", "1786521600")))[:6]
files = []
for dirpath, dirnames, filenames in os.walk(os.path.join(stage, root)):
    dirnames.sort()
    for name in filenames:
        files.append(os.path.join(dirpath, name))
files.sort()
with zipfile.ZipFile(out, "w", compression=zipfile.ZIP_DEFLATED) as zf:
    for path in files:
        rel = os.path.relpath(path, stage).replace(os.sep, "/")
        info = zipfile.ZipInfo(rel, date_time=date_time)
        info.external_attr = 0o644 << 16
        with open(path, "rb") as fh:
            zf.writestr(info, fh.read(), compress_type=zipfile.ZIP_DEFLATED)
print("zipped via python")
PY
fi

echo "==> Done"
ls -l "$ZIP_PATH"
sha256sum "$ZIP_PATH"
