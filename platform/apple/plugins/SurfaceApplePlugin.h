#import <Foundation/Foundation.h>
#import <TargetConditionals.h>
#include <stdint.h>
#include <stdlib.h>

typedef void (^SurfaceCompletion)(id value, NSString *error);
typedef void (^SurfaceOperation)(NSString *operation, NSDictionary *payload, SurfaceCompletion complete);

char *surface_apple_request(const char *plugin, const char *operation, const char *payload,
                            SurfaceOperation handler);

#define SURFACE_APPLE_PLUGIN(id, ...) \
    uint32_t surface_plugin_##id##_abi_version(void) { return 1; } \
    const char *surface_plugin_##id##_id(void) { return #id; } \
    char *surface_plugin_##id##_call(const char *operation, const char *payload) { \
        return surface_apple_request(#id, operation, payload, __VA_ARGS__); \
    } \
    void surface_plugin_##id##_free(char *response) { free(response); }

#if TARGET_OS_IOS
#import <UIKit/UIKit.h>
UIViewController *surface_apple_presenter(void);
#endif
