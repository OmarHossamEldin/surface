# Web Mode

SurfacePHP has two application models:

- **Native Mode:** PHP components are rendered by Rust/NSH without a
  browser engine.
- **Web Mode:** an existing PHP website retains its HTML, CSS and JavaScript
  and runs in the operating system's WebView. Its PHP backend runs locally
  with the bundled PHP interpreter, rather than requiring a remote server.

On Linux, Web Mode uses the installed WebKitGTK system library, not Electron
or a Chromium binary bundled with each application.

## Wrap an existing project

```sh
surface init --web .
surface build . ../my-app.surface
```

The wrapper detects the PHP front controller and framework, writes a
`surface.web.json` configuration, and can open the application immediately.
Use `--prepare` to generate the configuration without opening a window.

The original views, controllers and frontend are not rewritten. Laravel
Blade, Symfony Twig, and JavaScript frontends can use their existing HTTP
routes, sessions, POST requests and static assets. Frontend assets must be
built for production before packaging; a running Vite development server
is not a portable application dependency.

Composer dependencies must already be installed. Application-specific
databases, queues, external services, environment variables and writable
directories may require configuration. The wrapper does not automatically
transplant a production database or include local `.env` secrets.

## Local backend boundary

The local PHP server listens only on an ephemeral loopback port. The
launcher establishes a per-launch access token for the WebView, and the
router validates access before serving the application. Top-level WebView
navigation is restricted to the application's own origin.

This is an application-local server, not a public PHP hosting solution.
Web Mode is intended for trusted projects. Native plugin access is not
automatically exposed to website JavaScript; a separate explicit
origin-scoped bridge will be required.

Android requires a separate WebView host and bundled PHP HTTP backend.
Other platforms need their respective system WebView integrations.
