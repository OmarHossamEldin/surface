"""Exercise the PHP packages installed in Surface Go against the full native catalog."""
import json
from pathlib import Path
import runpy
import subprocess
import sys


root = Path(__file__).resolve().parents[1]
go = root / "apps/surface-go"
sdk = Path(sys.argv[1]).resolve() if len(sys.argv) > 1 else root / "dist/surface-sdk-dev/surface"
features = runpy.run_path(str(root / "scripts/native-features.py"))["resolve"](go)
assert features == {"speech", "photos", "files", "push", "editor", "rich-editor", "terminal",
                    "math", "highlight", "charts", "emoji-picker"}, features
plugins = runpy.run_path(str(root / "scripts/stage-plugins.py"))["discover"](go)
assert len(plugins) == 23, plugins.keys()
assert {"background_tasks", "ble", "calendar", "contacts", "force_update", "native_maps",
        "nfc", "screenshots", "shortcuts", "text_to_speech"} <= plugins.keys()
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
