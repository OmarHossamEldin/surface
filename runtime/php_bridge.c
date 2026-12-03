#include <sapi/embed/php_embed.h>
#include <Zend/zend_exceptions.h>
#include <stdlib.h>
#include <string.h>

#ifdef __ANDROID__
#include <android/log.h>
#define SURFACE_DIAGNOSTIC(...) __android_log_print(ANDROID_LOG_DEBUG, "SurfacePHP", __VA_ARGS__)
#else
#define SURFACE_DIAGNOSTIC(...) ((void)0)
#endif

#ifdef __ANDROID__
static void surface_android_ini_defaults(HashTable *configuration) {
    zval value;
    ZVAL_NEW_STR(&value, zend_string_init("0", sizeof("0") - 1, 1));
    zend_hash_str_update(configuration, "opcache.enable", sizeof("opcache.enable") - 1, &value);
    ZVAL_NEW_STR(&value, zend_string_init("1", sizeof("1") - 1, 1));
    zend_hash_str_update(configuration, "log_errors", sizeof("log_errors") - 1, &value);
}

static void surface_android_log(const char *message, int type) {
    (void)type;
    __android_log_write(ANDROID_LOG_ERROR, "SurfacePHP", message);
}
#endif

static int poisoned;

extern char *surface_native_dispatch(const char *, size_t, const char *, size_t, const char *, size_t);
extern void surface_native_result_free(char *);

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_surface_native_call, 0, 3, IS_STRING, 0)
    ZEND_ARG_TYPE_INFO(0, plugin, IS_STRING, 0)
    ZEND_ARG_TYPE_INFO(0, operation, IS_STRING, 0)
    ZEND_ARG_TYPE_INFO(0, payload, IS_STRING, 0)
ZEND_END_ARG_INFO()

PHP_FUNCTION(surface_native_call) {
    char *plugin, *operation, *payload;
    size_t plugin_len, operation_len, payload_len;
    ZEND_PARSE_PARAMETERS_START(3, 3)
        Z_PARAM_STRING(plugin, plugin_len)
        Z_PARAM_STRING(operation, operation_len)
        Z_PARAM_STRING(payload, payload_len)
    ZEND_PARSE_PARAMETERS_END();

    char *result = surface_native_dispatch(plugin, plugin_len, operation, operation_len, payload, payload_len);
    if (!result) {
        RETURN_STRING("{\"ok\":false,\"error\":\"Native plugin dispatch failed\"}");
    }
    RETVAL_STRING(result);
    surface_native_result_free(result);
}

static const zend_function_entry surface_functions[] = {
    ZEND_FE(surface_native_call, arginfo_surface_native_call)
    ZEND_FE_END
};

void surface_php_stop(void) {
    SURFACE_DIAGNOSTIC("PHP shutdown");
    zend_first_try {
        php_embed_shutdown();
    } zend_catch {
    } zend_end_try();
}

int surface_php_start(const char *path) {
    static char name[] = "surface";
    static char *argv[] = {name, NULL};
    poisoned = 0;
    SURFACE_DIAGNOSTIC("PHP startup");
#ifdef __ANDROID__
    /* Android's app sandbox does not allow OPcache's memfd locking.
     * This single-request runtime does not need an opcode cache. */
    php_embed_module.php_ini_ignore = 1;
    php_embed_module.ini_defaults = surface_android_ini_defaults;
    php_embed_module.log_message = surface_android_log;
#endif
    if (php_embed_init(1, argv) == FAILURE) return 0;

    volatile int ok = 0;
    zend_file_handle file;
    zend_stream_init_filename(&file, path);
    zend_first_try {
        ok = zend_register_functions(NULL, surface_functions, NULL, MODULE_TEMPORARY) == SUCCESS
            && zend_execute_scripts(ZEND_REQUIRE, NULL, 1, &file) == SUCCESS
            && !EG(exception);
        zend_destroy_file_handle(&file);
        if (EG(exception)) {
            SURFACE_DIAGNOSTIC("PHP startup exception type=%s", ZSTR_VAL(EG(exception)->ce->name));
            zend_clear_exception();
        }
    } zend_catch {
        ok = 0;
    } zend_end_try();
    if (!ok) surface_php_stop();
    SURFACE_DIAGNOSTIC("PHP startup result=%d", ok);
    return ok;
}

// kind: 0=null, 1=string, 2=false, 3=true, 4=double. A null id requests a snapshot.
char *surface_php_render(const char *id, size_t id_len, const char *event,
                         int kind, const char *value, size_t value_len, double number) {
    if (poisoned) return NULL;
    SURFACE_DIAGNOSTIC("PHP render event=%s kind=%d", id ? (kind == 0 ? "click" : "change") : "snapshot", kind);
    char *volatile output = NULL;
    // A host frame lets Zend propagate exceptions to the embedding caller
    // instead of treating a callback exception as an uncaught fatal error.
    zend_execute_data host_frame = {0};
    zend_execute_data *previous_frame = EG(current_execute_data);
    zend_first_try {
        EG(current_execute_data) = &host_frame;
        zval callable, result, args[3];
        ZVAL_STRING(&callable, id ? "Surface\\App::dispatch" : "Surface\\App::snapshot");
        ZVAL_UNDEF(&result);
        if (id) {
            ZVAL_STRINGL(&args[0], id, id_len);
            ZVAL_STRING(&args[1], event);
            if (kind == 1) ZVAL_STRINGL(&args[2], value, value_len);
            else if (kind == 2 || kind == 3) ZVAL_BOOL(&args[2], kind == 3);
            else if (kind == 4) ZVAL_DOUBLE(&args[2], number);
            else ZVAL_NULL(&args[2]);
        }
        if (call_user_function(NULL, NULL, &callable, &result, id ? 3 : 0, args) == SUCCESS
            && !EG(exception) && Z_TYPE(result) == IS_STRING
            && !memchr(Z_STRVAL(result), '\0', Z_STRLEN(result))) {
            output = malloc(Z_STRLEN(result) + 1);
            if (output) memcpy(output, Z_STRVAL(result), Z_STRLEN(result) + 1);
        }
        zval_ptr_dtor(&callable);
        if (id) for (int i = 0; i < 3; i++) zval_ptr_dtor(&args[i]);
        if (!Z_ISUNDEF(result)) zval_ptr_dtor(&result);
        if (EG(exception)) {
            SURFACE_DIAGNOSTIC("PHP callback exception type=%s", ZSTR_VAL(EG(exception)->ce->name));
            zend_clear_exception();
        }
    } zend_catch {
        free(output);
        output = NULL;
        poisoned = 1;
    } zend_end_try();
    EG(current_execute_data) = previous_frame;
    SURFACE_DIAGNOSTIC("PHP render success=%d", output != NULL);
    return output;
}

void surface_php_free(char *value) { free(value); }
