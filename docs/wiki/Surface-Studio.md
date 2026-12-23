# Surface Studio

Surface Studio ships in the desktop SDK for Linux x64, Windows x64 and
Apple silicon macOS. It runs on your computer without a Surface account.
You don't need a separate PHP, Composer or Bun installation to open Studio.

```sh
surface studio
```

The dashboard opens at `http://127.0.0.1:8731/`. Use `surface studio --no-open`
to start it without opening a browser. Stop it with Ctrl+C in the terminal.
Closing the browser tab leaves the server running.

## First build

1. Choose **New project** or **Import → Browse**. Select a trusted project
   containing `app.php` or `surface.web.json`. You can also paste an absolute path.
2. Choose **Check project**, then **Run locally**. For the starter app, click
   **Increment** to check the counter. Stop the task before starting a build.
3. Select **Builds**, the target format and **This computer**. Choose **Start build**.
4. Open the successful task and choose **Download**. Extract desktop ZIPs
   before launching the application.

Local desktop builds target the host OS. Local Android builds require Linux,
Android SDK 36 and a JDK; set `BUNDLETOOL_JAR` for AAB. Local device IPA
builds are experimental and require a Mac, Xcode, a prepared Surface source
checkout and Apple signing credentials. Web Mode has separate platform
limits; use the native starter for cross-platform testing.

## Build on another operating system

For example, a Linux workstation can request an iOS Simulator build on a
GitHub-hosted Mac. GitHub Actions uses the pushed branch. Uncommitted changes,
local environment files and local signing keys stay on your computer.

1. Install GitHub CLI and run `gh auth login`. Enable Actions in the project's
   repository. The account needs permission to dispatch workflows and read runs.
2. Save `owner/repository` and a branch in **Project settings → GitHub**.
3. In **Builds**, select **GitHub Actions → Create workflow**. Review
   `.github/workflows/surface-build.yml` and commit it to the default branch
   and the selected branch. Studio leaves existing workflow files untouched.
4. Select the target and start the build. Studio shows the run URL and retrieves
   the artifact. **Stop tracking** only stops local monitoring. Cancel a running
   job on GitHub to stop runner usage. GitHub billing and retention limits apply.

The bundled workflow targets a native app at repository root and pins the
SDK version it ships with. Update the download URL in an existing workflow
to use a newer SDK. Adjust the workflow for other layouts or dependencies.
The simulator ZIP runs on an Apple silicon iOS simulator. Installing on a
physical iPhone requires a signed IPA. Configure signing in GitHub secrets on
trusted branches only. See [signing and workflow configuration](https://github.com/SurfacePHP/studio#cross-platform-builds).
Building does not publish to an app store.

## Local data and agents

Studio stores its database, logs and outputs in `~/.surfacephp/studio`
(`%USERPROFILE%\.surfacephp\studio` on Windows). Set `SURFACE_STUDIO_DATA`
before launch to use a different directory. Keep tokens, signing passwords
and key files out of project settings and source control.

Use **MCP** to configure a client such as Claude Code or Codex. Default access
is read-only. Enable `--allow-builds` only for trusted projects: running a
check or a build can execute project code. Review reports before sharing;
automatic redaction can miss secrets. Raw logs may contain credentials.

Stop Studio before `surface upgrade`. `surface upgrade --check` checks the
configured release index. `surface upgrade --rollback` restores the previous
SDK, including its Studio version if it had one. It does not roll back project
files or the Studio database.
