#include <sapi/embed/php_embed.h>
#include <string.h>

int main(void)
{
    char name[] = "surface-php-smoke";
    char *argv[] = {name, NULL};
    if (php_embed_init(1, argv) == FAILURE) {
        return 1;
    }

    volatile int ok = 0;
    zend_first_try {
        zval result;
        ZVAL_UNDEF(&result);
        if (zend_eval_string("json_encode(['answer' => 42])", &result,
                             "SurfacePHP smoke") == SUCCESS &&
            Z_TYPE(result) == IS_STRING &&
            strcmp(Z_STRVAL(result), "{\"answer\":42}") == 0) {
            ok = 1;
        }
        zval_ptr_dtor(&result);
    } zend_catch {
        ok = 0;
    } zend_end_try();

    php_embed_shutdown();
    return ok ? 0 : 2;
}
