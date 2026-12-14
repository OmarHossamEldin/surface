"""Exercise the PHP packages installed in Surface Go against the full native catalog."""
import json
import re
from pathlib import Path
import runpy
import subprocess
import sys
import tempfile
import shutil


root = Path(__file__).resolve().parents[1]
go = root / "apps/surface-go"
packages = {p.parent.name: json.loads(p.read_text()) for p in (root / "plugins").glob("*/composer.json")}
required = json.loads((go / "composer.json").read_text())["require"]
assert len(packages) == 33
assert {"surfacephp/" + key for key in packages} == {k for k in required if k.startswith("surfacephp/")}
allowed = json.loads(subprocess.check_output(["php", "-r", r"""
require 'autoload.php';
echo json_encode((new ReflectionClass(Surface\PreviewPlugins::class))->getConstant('PLUGINS'), JSON_THROW_ON_ERROR);
"""], cwd=root))
routes = {}


def files(base, folder):
    return {p.relative_to(base): p.read_bytes() for p in (base / folder).rglob("*") if p.is_file()}


for slug, package in packages.items():
    source = root / "plugins" / slug
    installed = go / "vendor/surfacephp" / slug
    assert package["name"] == "surfacephp/" + slug and package["license"] == "MIT", slug
    assert (source / "LICENSE").is_file() and (source / "README.md").is_file(), slug
    for folder in ("src", "android", "native/apple-mobile"):
        assert files(source, folder) == files(installed, folder), f"Stale Surface Go copy: {slug}/{folder}"
    for path in (source / "src").rglob("*.php"):
        for plugin, operation in re.findall(r"Native::(?:call|request)\(\s*'([^']+)',\s*'([^']+)'", path.read_text()):
            assert plugin == package["extra"]["surfacephp"]["plugin"], path
            routes.setdefault(plugin, set()).add(operation)
assert routes == {plugin: set(ops) for plugin, ops in allowed.items()}, routes
print(f"33 MIT packages: matching Go sources and {sum(map(len, routes.values()))} preview operations")
sdk = Path(sys.argv[1]).resolve() if len(sys.argv) > 1 else root / "dist/surface-sdk-dev/surface"
resolve = runpy.run_path(str(root / "scripts/native-features.py"))["resolve"]
discover = runpy.run_path(str(root / "scripts/stage-plugins.py"))["discover"]
features = resolve(go)
assert features == {"speech", "photos", "files", "push", "editor", "rich-editor", "terminal",
                    "math", "highlight", "charts", "emoji-picker"}, features
plugins = discover(go)
assert len(plugins) == 23, plugins.keys()
apple = subprocess.check_output([sys.executable, root / "platform/apple/plugins/select.py", go], text=True)
assert {line.split("=", 1)[0] for line in apple.splitlines()} == set(plugins)
assert {"background_tasks", "ble", "calendar", "contacts", "force_update", "native_maps",
        "nfc", "screenshots", "shortcuts", "text_to_speech"} <= plugins.keys()
with tempfile.TemporaryDirectory() as work:
    project = Path(work)
    metadata = project / "vendor/composer/installed.json"
    metadata.parent.mkdir(parents=True)
    for slug, package in packages.items():
        if (root / "plugins" / slug / "android").exists():
            shutil.copytree(root / "plugins" / slug / "android", project / "vendor" / package["name"] / "android")
    for slug, package in packages.items():
        metadata.write_text(json.dumps({"packages": [package]}))
        if slug.replace("-", "_") in plugins:
            assert set(discover(project)) == {slug.replace("-", "_")} and not resolve(project), slug
        else:
            expected = {"photos": {"photos", "files"}, "syntax-highlight": {"highlight"}}.get(slug, {slug})
            assert not discover(project) and resolve(project) == expected, slug
    metadata.write_text('{"packages":[]}')
    assert not resolve(project) and not discover(project)
print("Isolated selection passed for all 33 packages and empty Core")
catalog = json.loads(subprocess.check_output([sdk, "--nsh-api"]))
components = {c["name"]: c for c in catalog["components"]}
result = json.loads(subprocess.check_output(["php"], cwd=root, input=r"""<?php
declare(strict_types=1);
require 'autoload.php';
require 'apps/surface-go/vendor/autoload.php';
use Surface\Charts\Charts;
use Surface\Editor\Editor;
use Surface\EmojiPicker\EmojiPicker;
use Surface\Math\Math;
use Surface\Photos\Photos;
use Surface\Push\Push;
use Surface\RichEditor\RichEditor;
use Surface\Speech\Speech;
use Surface\SyntaxHighlight\SyntaxHighlight;
use Surface\Terminal\Terminal;

$callback = static function (): void {};
$rows = [['x' => 1, 'y' => 3]];
$nodes = [
    Editor::view('code', 'hello', 'php', $callback), Editor::diff('diff', 'a', 'b'),
    RichEditor::view('doc', onChange: $callback), EmojiPicker::view('emoji', $callback),
    Terminal::view('term', $callback), Photos::picker('photos', $callback),
    Charts::line('line', $rows, 'x', 'y'), Charts::bar('bar', $rows, 'x', 'y'),
    Math::formula('formula', 'x^2'), SyntaxHighlight::code('syntax', "```\nhello", 'php'),
];
$props = [];
foreach ($nodes as $node) {
    $props[$node->id] = $node->props() + ['class' => $node->class];
    foreach ($node->children() as $child) {
        $props[$child->id] = $child->props();
    }
}
Push::available($callback);
Push::setPresentation(true, false, false, true, 'thread');
Speech::recognize($callback, 'en-US', false);
Photos::load('photo', $callback, 320, 0.8, true);
Editor::setValue('code', 'changed');
RichEditor::document('doc', $callback);
Terminal::write('term', 'hello');
Photos::pick($callback, limit: 2, maxDimension: 640, quality: 0.75);
echo json_encode([$props, Surface\NshCallbacks::calls()], JSON_THROW_ON_ERROR);
""", text=True))
nodes, calls = result
for node in nodes.values():
    spec = components[node["component"]]
    assert set(node["attributes"]) <= {p["name"] for p in spec["props"]}, node
    assert set(node["events"]) <= set(spec["events"]), node
assert nodes["syntax"]["attributes"]["markdown"].startswith("````php\n")
assert "fill-blue-500" in nodes["bar"]["class"]
assert "stroke-blue-500" in nodes["line"]["class"]
for call in calls:
    assert call["method"] in catalog["services"], call
    if call["method"] == "Component.call":
        identifier, method, *_ = call["arguments"]
        node = nodes[identifier]
        assert node["componentRef"] and method in {m["name"] for m in components[node["component"]]["methods"]}
assert calls[2]["arguments"] == [{"lang": "en-US", "interim": False}]
assert calls[3]["method"] == "Photos.loadPicked"
assert calls[-1]["method"] == "Picker.pickImages"
assert calls[-1]["arguments"] == [{"limit": 2, "maxDimension": 640, "quality": 0.75}]
print("23 native plugins and 10 NSH feature packages: selection, bindings and dispatch passed")
