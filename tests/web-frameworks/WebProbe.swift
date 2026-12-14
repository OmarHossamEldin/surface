#if os(iOS)
import UIKit
#else
import AppKit
#endif
import WebKit

let env = ProcessInfo.processInfo.environment
let launch = URL(string: env["SURFACE_TEST_URL"]!)!
#if os(macOS)
let application = NSApplication.shared
let window = NSWindow(contentRect: NSRect(x: 0, y: 0, width: 640, height: 480),
                      styleMask: [.titled, .closable], backing: .buffered, defer: false)
#endif
let config = WKWebViewConfiguration()
config.websiteDataStore = .nonPersistent()
#if os(macOS)
let web = WKWebView(frame: window.contentView!.bounds, configuration: config)
#endif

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
#if os(iOS)
            guard result as? String != "submitted" else { return }
            let file = URL(fileURLWithPath: NSHomeDirectory()).appendingPathComponent("Documents/result")
            try! (result as? String ?? "failed").write(to: file, atomically: true, encoding: .utf8)
#else
            switch result as? String {
            case "passed": exit(0)
            case "submitted": break
            default: exit(1)
            }
#endif
        }
    }
}

let probe = Probe()
#if os(iOS)
final class Delegate: UIResponder, UIApplicationDelegate {
    var window: UIWindow?
    func application(_ application: UIApplication,
                     didFinishLaunchingWithOptions options: [UIApplication.LaunchOptionsKey: Any]?) -> Bool {
        let window = UIWindow(frame: UIScreen.main.bounds)
        let web = WKWebView(frame: window.bounds, configuration: config)
        web.navigationDelegate = probe
        let controller = UIViewController()
        controller.view = web
        window.rootViewController = controller
        self.window = window
        window.makeKeyAndVisible()
        web.load(URLRequest(url: launch))
        return true
    }
}
UIApplicationMain(CommandLine.argc, CommandLine.unsafeArgv, nil, NSStringFromClass(Delegate.self))
#else
web.navigationDelegate = probe
window.contentView = web
window.makeKeyAndOrderFront(nil)
web.load(URLRequest(url: launch))
application.run()
#endif
