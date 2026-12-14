import AppKit
import WebKit

let env = ProcessInfo.processInfo.environment
let launch = URL(string: env["SURFACE_TEST_URL"]!)!
let application = NSApplication.shared
let window = NSWindow(contentRect: NSRect(x: 0, y: 0, width: 640, height: 480),
                      styleMask: [.titled, .closable], backing: .buffered, defer: false)
let config = WKWebViewConfiguration()
config.websiteDataStore = .nonPersistent()
let web = WKWebView(frame: window.contentView!.bounds, configuration: config)

final class Probe: NSObject, WKNavigationDelegate {
    func webView(_ view: WKWebView, decidePolicyFor action: WKNavigationAction,
                 decisionHandler: @escaping (WKNavigationActionPolicy) -> Void) {
        let url = action.request.url
        decisionHandler(url?.scheme == launch.scheme && url?.host == launch.host &&
                        url?.port == launch.port ? .allow : .cancel)
    }

    func webView(_ view: WKWebView, didFinish navigation: WKNavigation!) {
        view.evaluateJavaScript(env["SURFACE_TEST_SCRIPT"]!) { result, error in
            print("WKWebView:", result ?? "no result", error?.localizedDescription ?? "")
            switch result as? String {
            case "passed": exit(0)
            case "submitted": break
            default: exit(1)
            }
        }
    }
}

let probe = Probe()
web.navigationDelegate = probe
window.contentView = web
window.makeKeyAndOrderFront(nil)
web.load(URLRequest(url: launch))
application.run()
