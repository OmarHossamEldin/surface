#!/usr/bin/env bash
set -euo pipefail
bundle="${1:?Expected signed device app}"
work="$(mktemp -d)"
trap 'rm -rf -- "$work"' EXIT
fail() { echo "iOS signing: $*" >&2; exit 1; }
read_field() { /usr/bin/plutil -extract "$2" raw -o - "$1"; }
profile="$work/profile.plist"
signed="$work/signed.plist"
/usr/bin/codesign --verify --strict --deep -R='anchor apple generic' "$bundle"
/usr/bin/codesign -d --extract-certificates="$work/cert" "$bundle"
/usr/bin/codesign -d --entitlements - "$bundle" > "$signed"
/usr/bin/security cms -D -i "$bundle/embedded.mobileprovision" -o "$profile"
[[ "$(read_field "$bundle/Info.plist" CFBundleSupportedPlatforms.0)" == iPhoneOS ]] ||
    fail "Expected an iPhoneOS build"
app="$(read_field "$bundle/Info.plist" CFBundleIdentifier)"
prefix="$(read_field "$profile" ApplicationIdentifierPrefix.0)"
allowed="$(read_field "$profile" Entitlements.application-identifier)"
actual="$(read_field "$signed" application-identifier)"
[[ "$actual" == "$prefix.$app" ]] || fail "Entitlements do not match the bundle identifier"
if [[ "$allowed" == *'*' ]]; then
    [[ "$actual" == "${allowed%\*}"* ]] || fail "Profile does not cover this app"
else
    [[ "$allowed" == "$actual" ]] || fail "Profile does not cover this app"
fi
team="$(/usr/libexec/PlistBuddy -c 'Print :com.apple.developer.team-identifier' "$signed")"
[[ -n "$team" && "$team" == "$(read_field "$profile" TeamIdentifier.0)" ]] ||
    fail "Profile and signature use different teams"
expiry="$(read_field "$profile" ExpirationDate)"
php -r 'exit(strtotime($argv[1]) > time() ? 0 : 1);' "$expiry" || fail "Expired provisioning profile"
index=0
while read_field "$profile" "DeveloperCertificates.$index" > "$work/encoded" 2>/dev/null; do
    /usr/bin/base64 -D -i "$work/encoded" -o "$work/profile.cer"
    if cmp -s "$work/cert0" "$work/profile.cer"; then exit 0; fi
    index=$((index + 1))
done
fail "Signing certificate missing from provisioning profile"
