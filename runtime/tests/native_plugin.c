#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

uint32_t surface_plugin_abi_version(void) { return ABI_VERSION; }
const char *surface_plugin_id(void) { return PLUGIN_ID; }

char *surface_plugin_call(const char *operation, const char *payload) {
    static int count;
    if (!strcmp(operation, "null")) return NULL;
    if (!strcmp(operation, "badJson")) return strdup("{");
    if (!strcmp(operation, "badEnvelope")) return strdup("{\"ok\":true}");
    if (!strcmp(operation, "badUtf8")) return strdup("\xff");
    if (!strcmp(operation, "fail")) return strdup("{\"ok\":false,\"error\":\"fixture error\"}");
    if (!strcmp(operation, "count")) {
        char buffer[64];
        snprintf(buffer, sizeof(buffer), "{\"ok\":true,\"value\":%d}", ++count);
        return strdup(buffer);
    }
    size_t size = strlen(payload) + 32;
    char *result = malloc(size);
    if (result) snprintf(result, size, "{\"ok\":true,\"value\":%s}", payload);
    return result;
}

void surface_plugin_free(char *result) { free(result); }
