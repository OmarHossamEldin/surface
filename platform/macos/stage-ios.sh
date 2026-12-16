#!/usr/bin/env bash
set -euo pipefail
stage="${1:?SDK directory required}"
install -m 755 platform/macos/build-ios.sh "$stage/"
git archive --format=tar.gz -o "$stage/ios-builder.tar.gz" HEAD -- \
    Cargo.toml Cargo.lock runtime nsh-backend platform/apple scripts src autoload.php \
    composer.json composer.lock LICENSE NSH-LICENSE resources
