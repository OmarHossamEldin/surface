#include <sapi/embed/php_embed.h>

int main(int argc, char **argv) {
    php_embed_module.php_ini_ignore = 1;
    if (php_embed_init(argc, argv) == FAILURE) {
        return 1;
    }
    int status = zend_eval_string("echo PHP_VERSION, PHP_EOL;", NULL, "surface smoke");
    php_embed_shutdown();
    return status == SUCCESS ? 0 : 1;
}
