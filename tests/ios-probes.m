#import "SurfaceApplePlugin.h"
#define DECLARE(name) extern char *surface_plugin_##name##_call(const char *, const char *);
DECLARE(force_update)
DECLARE(background_tasks)
DECLARE(camera)
DECLARE(location)
DECLARE(screenshots)
DECLARE(shortcuts)
DECLARE(biometrics)
typedef char *(*Call)(const char *, const char *);
static NSDictionary *invoke(Call fn, const char *op, NSDictionary *args) {
    NSData *data = [NSJSONSerialization dataWithJSONObject:args options:0 error:nil];
    NSString *json = [[NSString alloc] initWithData:data encoding:NSUTF8StringEncoding];
    char *raw = fn(op,json.UTF8String);
    NSData *bytes = [NSData dataWithBytesNoCopy:raw length:strlen(raw) freeWhenDone:YES];
    NSDictionary *reply = [NSJSONSerialization JSONObjectWithData:bytes options:0 error:nil];
    NSCAssert([reply[@"ok"] boolValue], @"%s: %@", op, reply);
    return reply[@"value"];
}
static id request(Call fn, const char *op, NSDictionary *args) {
    NSDictionary *pending = invoke(fn,op,args);
    for (int i=0; i<1400; ++i) {
        NSDictionary *result = invoke(fn,"poll",pending);
        if ([result[@"done"] boolValue]) return result[@"value"];
        [NSThread sleepForTimeInterval:0.05];
    }
    [NSException raise:@"Timeout" format:@"%s",op];
    return nil;
}
#define CHECK(test) NSCAssert((test), @"Failed: %s", #test)
static void test(void) {
    NSDictionary *version = request(surface_plugin_force_update_call,"check",@{@"minimum":@18});
    CHECK([version[@"installed"] isEqual:@17] && [version[@"required"] boolValue]);
    CHECK([request(surface_plugin_background_tasks_call,"drain",@{}) isEqual:@[]]);
    NSDictionary *item = @{@"id":@"abc",@"label":@"New"};
    CHECK([request(surface_plugin_shortcuts_call,"set",item) boolValue]);
    CHECK([request(surface_plugin_shortcuts_call,"ids",@{}) containsObject:@"abc"]);
    CHECK([request(surface_plugin_shortcuts_call,"remove",item) boolValue]);
    CHECK([request(surface_plugin_shortcuts_call,"ids",@{}) count]==0);
    CHECK([request(surface_plugin_camera_call,"isAvailable",@{}) isKindOfClass:NSNumber.class]);
    CHECK([request(surface_plugin_biometrics_call,"isAvailable",@{}) isKindOfClass:NSNumber.class]);
    NSString *path = request(surface_plugin_screenshots_call,"capture",@{});
    CHECK([UIImage imageWithContentsOfFile:path].size.width>0);
    NSDictionary *fix = request(surface_plugin_location_call,"current",@{});
    CHECK(fabs([fix[@"latitude"] doubleValue]-52.52)<0.01);
    CHECK(fabs([fix[@"longitude"] doubleValue]-13.405)<0.01);
}
@interface Probe : UIResponder <UIApplicationDelegate>
@property(nonatomic,strong) UIWindow *window;
@end
@implementation Probe
- (BOOL)application:(UIApplication *)app didFinishLaunchingWithOptions:(NSDictionary *)options {
    self.window = [[UIWindow alloc] initWithFrame:UIScreen.mainScreen.bounds];
    self.window.rootViewController = [UIViewController new];
    self.window.rootViewController.view.backgroundColor = UIColor.systemBlueColor;
    [self.window makeKeyAndVisible];
    return YES;
}
- (void)applicationDidBecomeActive:(UIApplication *)app {
    static dispatch_once_t once;
    dispatch_once(&once, ^{
        dispatch_after(dispatch_time(DISPATCH_TIME_NOW,NSEC_PER_SEC),dispatch_get_global_queue(QOS_CLASS_DEFAULT,0),^{
            NSString *result = @"PASS\n";
            @try { test(); } @catch(NSException *e) { result = e.description; }
            [result writeToFile:[NSHomeDirectory() stringByAppendingPathComponent:@"Documents/result"]
                    atomically:YES encoding:NSUTF8StringEncoding error:nil];
        });
    });
}
@end
int main(int argc,char **argv) {
    @autoreleasepool { return UIApplicationMain(argc,argv,nil,NSStringFromClass(Probe.class)); }
}
