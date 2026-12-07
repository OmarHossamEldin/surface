#import "SurfaceApplePlugin.h"
#include <stdlib.h>
#include <string.h>

static char *encode(NSDictionary *envelope)
{
    NSData *data = [NSJSONSerialization dataWithJSONObject:envelope options:0 error:NULL];
    if (!data) return strdup("{\"ok\":false,\"error\":\"Cannot encode native result\"}");
    NSString *json = [[NSString alloc] initWithData:data encoding:NSUTF8StringEncoding];
    return strdup(json.UTF8String);
}

static NSDictionary *success(id value)
{
    return @{@"ok": @YES, @"value": value ?: NSNull.null};
}

static NSDictionary *failure(NSString *error)
{
    return @{@"ok": @NO, @"error": error};
}

char *surface_apple_request(const char *plugin, const char *operation, const char *payload,
                            SurfaceOperation handler)
{
    @autoreleasepool {
        static NSMutableDictionary *requests;
        static dispatch_once_t once;
        dispatch_once(&once, ^{ requests = [NSMutableDictionary new]; });
        NSString *name = [NSString stringWithUTF8String:operation];
        NSData *data = [[NSString stringWithUTF8String:payload] dataUsingEncoding:NSUTF8StringEncoding];
        id args = data ? [NSJSONSerialization JSONObjectWithData:data options:0 error:NULL] : nil;
        if ([args isKindOfClass:NSArray.class] && [args count] == 0) args = @{};
        if (!name || ![args isKindOfClass:NSDictionary.class]) return encode(failure(@"Invalid request"));
        NSString *prefix = [NSString stringWithUTF8String:plugin];
        if ([name isEqualToString:@"poll"]) {
            NSString *token = args[@"request"];
            if (![token isKindOfClass:NSString.class]) return encode(failure(@"Invalid request handle"));
            NSString *key = [prefix stringByAppendingString:token];
            @synchronized (requests) {
                id entry = requests[key];
                if (!entry) return encode(failure(@"Unknown request"));
                if (entry == NSNull.null) return encode(success(@{@"done": @NO}));
                [requests removeObjectForKey:key];
                return encode(entry);
            }
        }
        NSString *token = NSUUID.UUID.UUIDString;
        NSString *key = [prefix stringByAppendingString:token];
        @synchronized (requests) {
            if (requests.count >= 256) return encode(failure(@"Too many outstanding requests"));
            requests[key] = NSNull.null;
        }
        SurfaceCompletion complete = ^(id value, NSString *error) {
            @synchronized (requests) {
                if (requests[key] == NSNull.null) {
                    requests[key] = error ? failure(error) : success(@{@"done": @YES, @"value": value ?: NSNull.null});
                }
            }
        };
        dispatch_after(dispatch_time(DISPATCH_TIME_NOW, 600 * NSEC_PER_SEC), dispatch_get_global_queue(QOS_CLASS_UTILITY, 0), ^{
            @synchronized (requests) { [requests removeObjectForKey:key]; }
        });
        dispatch_async(dispatch_get_main_queue(), ^{ handler(name, args, complete); });
        return encode(success(@{@"request": token}));
    }
}

#if TARGET_OS_IOS
UIViewController *surface_apple_presenter(void)
{
    for (UIScene *scene in UIApplication.sharedApplication.connectedScenes) {
        if (![scene isKindOfClass:UIWindowScene.class] ||
            scene.activationState != UISceneActivationStateForegroundActive) continue;
        for (UIWindow *window in ((UIWindowScene *)scene).windows) {
            if (!window.isKeyWindow || window.hidden) continue;
            UIViewController *controller = window.rootViewController;
            // Avoid presenting over another system dialog.
            if (controller.presentedViewController) return nil;
            return controller;
        }
    }
    // Some hosts use the pre-scene app lifecycle.
    if (UIApplication.sharedApplication.applicationState == UIApplicationStateActive &&
        UIApplication.sharedApplication.connectedScenes.count == 0) {
        for (UIWindow *window in UIApplication.sharedApplication.windows) {
            if (!window.isKeyWindow || window.hidden) continue;
            UIViewController *controller = window.rootViewController;
            return controller.presentedViewController ? nil : controller;
        }
    }
    return nil;
}
#endif
