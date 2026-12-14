#!/usr/bin/env python3
"""Emit a v1 static dispatch table for explicitly selected plugin IDs."""
import re
import sys

ids = sys.argv[1:]
if len(set(ids)) != len(ids) or any(not re.fullmatch(r"[a-z][a-z0-9_]{0,63}", i) for i in ids):
    sys.exit("Invalid or duplicate plugin ID")

print("""#include <stdint.h>
#include <string.h>
#include <stdlib.h>
typedef struct {
    uint32_t (*version)(void);
    const char *(*id)(void);
    char *(*call)(const char *, const char *);
    void (*free)(char *);
} Plugin;""")
print("void surface_apple_plugins_start(void) {")
if "background_tasks" in ids:
    print("    extern void surface_background_start(void); surface_background_start();")
print("}")
for i in ids:
    print(f"""extern uint32_t surface_plugin_{i}_abi_version(void);
extern const char *surface_plugin_{i}_id(void);
extern char *surface_plugin_{i}_call(const char *, const char *);
extern void surface_plugin_{i}_free(char *);""")
print("static const Plugin plugins[] = {")
for i in ids:
    print(f"    {{surface_plugin_{i}_abi_version, surface_plugin_{i}_id, surface_plugin_{i}_call, surface_plugin_{i}_free}},")
print("""    {0, 0, 0, 0}
};
int surface_apple_plugin_call(const char *id, const char *operation, const char *payload, char **response)
{
    *response = NULL;
    for (const Plugin *p = plugins; p->id; ++p) {
        if (strcmp(p->id(), id)) continue;
        if (p->version() != 1) return -1;
        char *result = p->call(operation, payload);
        if (!result) return -1;
        *response = strdup(result);
        p->free(result);
        return *response ? 1 : -1;
    }
    return 0;
}
void surface_apple_plugin_free(char *response) { free(response); }""")
