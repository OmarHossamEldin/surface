#include <jni.h>
#include <pthread.h>
#include <stdlib.h>
#include <string.h>

static pthread_mutex_t host_lock = PTHREAD_MUTEX_INITIALIZER;
static JavaVM *host_vm;
static jobject host_activity;

void surface_android_install_plugin_host(JNIEnv *env, jobject activity, jboolean install) {
    pthread_mutex_lock(&host_lock);
    if (install) {
        jobject reference = (*env)->NewGlobalRef(env, activity);
        if (reference) {
            if (host_activity) (*env)->DeleteGlobalRef(env, host_activity);
            (*env)->GetJavaVM(env, &host_vm);
            host_activity = reference;
        }
    } else if (host_activity && (*env)->IsSameObject(env, host_activity, activity)) {
        (*env)->DeleteGlobalRef(env, host_activity);
        host_activity = NULL;
    }
    pthread_mutex_unlock(&host_lock);
}

/* 0: no Java plugin with this id; 1: returned envelope; -1: JNI failure. */
int surface_android_plugin_call(const char *id, const char *operation, const char *payload,
                                char **response) {
    *response = NULL;
    pthread_mutex_lock(&host_lock);
    JavaVM *vm = host_vm;
    pthread_mutex_unlock(&host_lock);
    if (!vm) return 0;

    JNIEnv *env = NULL;
    jint state = (*vm)->GetEnv(vm, (void **)&env, JNI_VERSION_1_6);
    int attached = state == JNI_EDETACHED;
    if (attached) {
        if ((*vm)->AttachCurrentThread(vm, &env, NULL) != JNI_OK) return -1;
    } else if (state != JNI_OK) {
        return -1;
    }

    int status = -1;
    if ((*env)->PushLocalFrame(env, 8) != JNI_OK) goto finish;
    pthread_mutex_lock(&host_lock);
    int has_host = host_activity != NULL;
    jobject activity = has_host ? (*env)->NewLocalRef(env, host_activity) : NULL;
    pthread_mutex_unlock(&host_lock);
    if (!has_host) {
        status = 0;
        goto pop;
    }
    if (!activity) goto pop;

    jclass type = (*env)->GetObjectClass(env, activity);
    if (!type) goto pop;
    jmethodID method = (*env)->GetMethodID(env, type, "dispatchSurfacePlugin",
                                         "(Ljava/lang/String;Ljava/lang/String;[B)[B");
    if (!method) goto pop;
    jstring java_id = (*env)->NewStringUTF(env, id);
    if (!java_id) goto pop;
    jstring java_operation = (*env)->NewStringUTF(env, operation);
    if (!java_operation) goto pop;
    size_t size = strlen(payload);
    if (size > 2147483647) goto pop;
    jbyteArray java_payload = (*env)->NewByteArray(env, (jsize)size);
    if (!java_payload) goto pop;
    (*env)->SetByteArrayRegion(env, java_payload, 0, (jsize)size, (const jbyte *)payload);
    if ((*env)->ExceptionCheck(env)) goto pop;
    jbyteArray result = (*env)->CallObjectMethod(env, activity, method,
                                                java_id, java_operation, java_payload);
    if ((*env)->ExceptionCheck(env)) goto pop;
    if (!result) {
        status = 0;
        goto pop;
    }
    jsize length = (*env)->GetArrayLength(env, result);
    char *buffer = malloc((size_t)length + 1);
    if (!buffer) goto pop;
    (*env)->GetByteArrayRegion(env, result, 0, length, (jbyte *)buffer);
    if ((*env)->ExceptionCheck(env) || memchr(buffer, '\0', (size_t)length)) {
        free(buffer);
        goto pop;
    }
    buffer[length] = '\0';
    *response = buffer;
    status = 1;

pop:
    (*env)->PopLocalFrame(env, NULL);
finish:
    if ((*env)->ExceptionCheck(env)) (*env)->ExceptionClear(env);
    if (attached) (*vm)->DetachCurrentThread(vm);
    return status;
}

void surface_android_plugin_free(char *response) {
    free(response);
}
