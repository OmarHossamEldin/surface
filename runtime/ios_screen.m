#import <UIKit/UIKit.h>
#import <objc/runtime.h>
#include <stdbool.h>

static UIWindow *surfaceWindow(void) {
    for (UIScene *scene in UIApplication.sharedApplication.connectedScenes) {
        if (![scene isKindOfClass:UIWindowScene.class]) continue;
        UIWindow *window = ((UIWindowScene *)scene).keyWindow;
        if (window) return window;
    }
    return nil;
}

void surface_ios_keep_awake(bool enabled) {
    [UIApplication sharedApplication].idleTimerDisabled = enabled;
}

static CGFloat originalBrightness = -1;
static CGFloat requestedBrightness = -1;
static bool shieldEnabled = false;
static UIView *shield;
static __weak UIWindow *observed;

bool surface_ios_windowed(void) {
    UIWindow *window = surfaceWindow();
    if (!window) return false;
    CGSize screen = window.windowScene.screen.bounds.size;
    CGSize bounds = window.bounds.size;
    return bounds.width + 1 < screen.width || bounds.height + 1 < screen.height;
}

static void refreshWindow(BOOL deactivating) {
    UIWindow *window = observed;
    if (!window) return;
    BOOL active = !deactivating && window.windowScene.activationState == UISceneActivationStateForegroundActive;
    UIScreen *screen = window.windowScene.screen;
    if (shieldEnabled && (!active || screen.isCaptured)) {
        if (!shield) {
            shield = [[UIView alloc] initWithFrame:window.bounds];
            shield.backgroundColor = UIColor.blackColor;
            shield.autoresizingMask = UIViewAutoresizingFlexibleWidth | UIViewAutoresizingFlexibleHeight;
        }
        [window addSubview:shield];
    } else {
        [shield removeFromSuperview];
        shield = nil;
    }
    if (active && requestedBrightness >= 0) {
        if (originalBrightness < 0) originalBrightness = screen.brightness;
        screen.brightness = requestedBrightness;
    } else if (originalBrightness >= 0) {
        screen.brightness = originalBrightness;
        originalBrightness = -1;
    }
}

static bool observeWindow(void) {
    observed = surfaceWindow();
    if (!observed) return false;
    static dispatch_once_t once;
    dispatch_once(&once, ^{
        for (NSNotificationName name in @[UISceneWillDeactivateNotification, UISceneDidActivateNotification,
                                          UIScreenCapturedDidChangeNotification]) {
            [NSNotificationCenter.defaultCenter addObserverForName:name object:nil queue:NSOperationQueue.mainQueue
                usingBlock:^(NSNotification *note) {
                    if ([note.object isKindOfClass:UIScene.class] && note.object != observed.windowScene) return;
                    refreshWindow([note.name isEqualToString:UISceneWillDeactivateNotification]);
                }];
        }
    });
    return true;
}

bool surface_ios_brightness(double level) {
    if (!observeWindow()) return false;
    requestedBrightness = level;
    refreshWindow(NO);
    return true;
}

bool surface_ios_privacy(bool enabled) {
    if (!observeWindow()) return false;
    shieldEnabled = enabled;
    refreshWindow(NO);
    return true;
}

static BOOL prefersHidden(id controller, SEL selector) {
    return [objc_getAssociatedObject(controller, selector) boolValue];
}

bool surface_ios_indicator(bool hidden) {
    UIViewController *controller = surfaceWindow().rootViewController;
    if (!controller || controller.class == UIViewController.class) return false;
    SEL selector = @selector(prefersHomeIndicatorAutoHidden);
    // Add only the missing override on NSH's concrete root, never replace UIKit methods.
    Method base = class_getInstanceMethod(UIViewController.class, selector);
    if (!class_addMethod(controller.class, selector, (IMP)prefersHidden, method_getTypeEncoding(base))
        && class_getMethodImplementation(controller.class, selector) != (IMP)prefersHidden) return false;
    objc_setAssociatedObject(controller, selector, @(hidden), OBJC_ASSOCIATION_RETAIN_NONATOMIC);
    [controller setNeedsUpdateOfHomeIndicatorAutoHidden];
    return true;
}
