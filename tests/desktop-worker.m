#import <Foundation/Foundation.h>
#include <dlfcn.h>

// Mirror the runtime: PHP requests and polls on a worker; AppKit owns main.
int main(int argc, char **argv) {
    @autoreleasepool {
        void *library = dlopen(argv[1], RTLD_NOW | RTLD_LOCAL);
        if (!library) { NSLog(@"%s", dlerror()); return 1; }
        char *(*call)(const char *, const char *) = dlsym(library,"surface_plugin_call");
        void (*releaseReply)(char *) = dlsym(library,"surface_plugin_free");
        if (!call || !releaseReply) return 1;
        NSString *name = [NSString stringWithUTF8String:argv[2]];
        BOOL available = [name isEqual:@"biometrics"];
        const char *op = available ? "isAvailable" : [name isEqual:@"share"] ? "text" :
            [name isEqual:@"camera"] ? "capture" : "current";
        dispatch_async(dispatch_get_global_queue(QOS_CLASS_DEFAULT,0), ^{
            NSDictionary *(^invoke)(const char *,const char *) = ^NSDictionary *(const char *method,const char *body) {
                char *raw = call(method,body);
                if (!raw) exit(2);
                NSData *data = [NSData dataWithBytes:raw length:strlen(raw)];
                releaseReply(raw);
                return [NSJSONSerialization JSONObjectWithData:data options:0 error:NULL];
            };
            NSDictionary *pending = invoke(op,"{}");
            if (![pending[@"value"][@"request"] isKindOfClass:NSString.class]) exit(3);
            NSData *body = [NSJSONSerialization dataWithJSONObject:pending[@"value"] options:0 error:NULL];
            NSString *json = [[NSString alloc] initWithData:body encoding:NSUTF8StringEncoding];
            for (int i=0;i<500;i++) {
                NSDictionary *reply = invoke("poll",json.UTF8String);
                if (![reply[@"ok"] boolValue]) {
                    NSString *expected = @{@"camera":@"Missing camera purpose",
                        @"location":@"Missing location purpose",
                        @"share":@"Sharing requires text and an active window."}[name];
                    NSLog(@"%@ returned %@",name,reply);
                    exit([reply[@"error"] isEqual:expected] ? 0 : 4);
                }
                if ([reply[@"value"][@"done"] boolValue])
                    exit(available && [reply[@"value"][@"value"] isKindOfClass:NSNumber.class] ? 0 : 5);
                [NSThread sleepForTimeInterval:.01];
            }
            exit(6);
        });
        [NSRunLoop.mainRunLoop runUntilDate:[NSDate dateWithTimeIntervalSinceNow:15]];
        return 7;
    }
}
