# Private beta acceptance record

Local development builds, 2026-12-13. SDK `2adb104`, Go `21aa2bd`, Android
API 35 emulator and Linux x64. Hardware evidence below is from earlier Redmi
Note 15 Pro 5G runs. The local ZIP and APK are not published releases.

`tests/plugin-packages.php` checks license metadata, matching Go and source
trees, all 63 preview operations, selection of each package in isolation and
empty Core. `tests/private-artifacts.php` compares the built SDK ZIP and Go APK.
These checks do not establish behavior on every OS. The table records the
strongest available evidence per plugin and work still needed.

| Package | Evidence | Remaining check or limitation |
| --- | --- | --- |
| Device | Linux offline install, dispatch and standalone packaging; Android and Windows probes | Apple smoke |
| Clipboard | Desktop text round trip | Windows RDP contention |
| Files | Desktop picker, Android chunk API | Large-file streaming and cancellation on hardware |
| Notifications | Local delivery APIs and Android scheduled job | Denial and disabled channels on hardware |
| Network | Desktop status | Live connection transitions |
| Secure Storage | Windows DPAPI round trip | Android key invalidation, Apple Keychain |
| Camera | Android system camera produced two full-size JPEGs, decoded by recipient | OEM cancellation and output handling |
| Biometrics | Redmi cancel and authenticate | Lockout and unavailable hardware |
| Haptics | Redmi disabled feedback and working vibration | Amplitude depends on hardware |
| Location | Redmi services off, then current fix | One-shot only; no continuous tracking |
| Share | Two private JPEGs read by a separate Android app | Chooser handoff is not delivery confirmation |
| Permissions | Android camera deny, retry, grant | Permanent denial and settings recovery |
| QR Scanner | Redmi QR and barcode; Go scanner cancellation | Physical camera pairing in Go |
| Text to Speech | Redmi Russian playback | Missing language data |
| Contacts | Android create, pick and cancel | Editors may omit confirmation |
| Calendar | Redmi handoff; fixture saved and queried event times | Account and editor variations |
| NFC | Redmi non-NDEF inspection; Android NDEF codec tests | Physical formatted writable tag |
| Force Update | Version comparison and Redmi Play Store launch | Unpublished app has no store listing |
| Shortcuts | Dynamic registration and Redmi home screen pinning | Launcher-specific menu visibility |
| Screenshots | Android PNG and secure flag | OEM restrictions |
| Background Tasks | Scheduled ID consumed after app backgrounding | No arbitrary background PHP |
| Native Maps | Android native dialog, marker, zoom, recenter and external intents | Real-device gestures and offline fallback |
| BLE | Redmi discovery; virtual GATT binary write, read and disconnect | Physical peripheral and MTU limits |
| Photos | Redmi picker; emulator resize, decode, cancel | iOS embedded picker |
| Speech | Redmi dictation and Android fixture callbacks | Offline and language availability |
| Push | Test provider lifecycle only | Deferred: platform bindings and live delivery |
| Editor | Linux read/write | Mobile keyboard and selection |
| Rich Editor | Linux document round trip | Mobile formatting and selection |
| Terminal | Linux display/write | Mobile input |
| Charts | Linux bar and line rendering | Mobile sizing |
| Emoji Picker | Linux selection | Mobile keyboard interaction |
| Math | Linux formula rendering | Mobile layout |
| Syntax Highlight | Linux PHP token colors | Mobile rendering |

## Release decision

The 0.3.0 Linux development candidate passed the packaged Native → local
PHP → Native round trip, Blade/Livewire and Twig interactions, JavaScript
form submission and server-side Device access. A rebuilt Android Go client
passed the API 35 emulator suite against that SDK. These are development
builds; both downloadable private previews are still 0.1.1.

Keep private beta closed. The Linux development ZIP passed offline install of
all 33 packages, selective packaging, upgrade and rollback. Android Go passed
pairing, plugin dispatch, reload and reconnect. After terminating the PHP
worker, the test confirmed a new PID, restored counter, fresh plugin result
and successful increment. Require matching Windows/macOS
archive tests, iOS simulator verification, signed client distribution and
hardware follow-up before promoting the build. GitHub Actions currently
reports a billing block and the private submodule read secret is absent.
