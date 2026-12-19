<?php

declare(strict_types=1);

$ids = array_slice($argv, 1);
if (
    count(array_unique($ids)) !== count($ids)
    || array_any($ids, fn($id) => !preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $id))
) {
    fwrite(STDERR, "Invalid or duplicate plugin ID\n");
    exit(1);
}
?>
#include <stdint.h>
#include <string.h>
#include <stdlib.h>
const char *surface_link_scheme(void) {
<?php if (in_array('deep_links', $ids, true)): ?>
    extern const char *surface_deep_links_scheme(void);
    return surface_deep_links_scheme();
<?php else: ?>
    return NULL;
<?php endif; ?>
}
void surface_link_open(const char *url) {
    (void)url;
<?php if (in_array('deep_links', $ids, true)): ?>
    extern void surface_deep_links_open(const char *);
    surface_deep_links_open(url);
<?php endif; ?>
}
void surface_remote_event(int kind, const void *data, size_t length) {
    (void)kind; (void)data; (void)length;
<?php if (in_array('firebase', $ids, true)): ?>
    extern void surface_firebase_event(int, const void *, size_t);
    surface_firebase_event(kind, data, length);
<?php endif; ?>
}
typedef struct {
    uint32_t (*version)(void);
    const char *(*id)(void);
    char *(*call)(const char *, const char *);
    void (*free)(char *);
} Plugin;
void surface_apple_plugins_start(void) {
<?php if (in_array('background_tasks', $ids, true)): ?>
    extern void surface_background_start(void); surface_background_start();
<?php endif; ?>
}
<?php foreach ($ids as $id): ?>
extern uint32_t surface_plugin_<?= $id ?>_abi_version(void);
extern const char *surface_plugin_<?= $id ?>_id(void);
extern char *surface_plugin_<?= $id ?>_call(const char *, const char *);
extern void surface_plugin_<?= $id ?>_free(char *);
<?php endforeach; ?>
static const Plugin plugins[] = {
<?php foreach ($ids as $id): ?>
    {surface_plugin_<?= $id ?>_abi_version, surface_plugin_<?= $id ?>_id, surface_plugin_<?= $id ?>_call, surface_plugin_<?= $id ?>_free},
<?php endforeach; ?>
    {0, 0, 0, 0}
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
void surface_apple_plugin_free(char *response) { free(response); }
