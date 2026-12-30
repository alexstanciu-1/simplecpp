#include <jni.h>
#include "embedded_smoke.h"

/* Runtime 2 borrows this context and its JNI local reference for one UI-thread call. */
typedef struct {
	JNIEnv *env;
	jobject view;
	jmethodID attached;
	int32_t ready;
	jint calls;
} android_smoke_context;

static int32_t webview_host_ready(void *opaque)
{
	android_smoke_context *context = opaque;
	context->calls++;
	if (context->view == NULL) {
		context->ready = 0;
	} else {
		JNIEnv *env = context->env;
		jboolean attached = (*env)->CallBooleanMethod(env, context->view, context->attached);
		context->ready = (*env)->ExceptionCheck(env) ? -1 : (int32_t) (attached == JNI_TRUE);
	}
	return context->ready;
}

JNIEXPORT jint JNICALL Java_dev_simplecpp_smoke_ScppMobileSmokeActivity_nativeObserve(
	JNIEnv *env, jclass type, jobject view, jbyteArray destination, jintArray details)
{
	(void) type;
	uint8_t bytes[4096];
	size_t written = 0;
	if (destination == NULL || details == NULL || (*env)->GetArrayLength(env, details) < 3) {
		return -1;
	}
	jsize capacity = (*env)->GetArrayLength(env, destination);
	if (capacity < 1 || (size_t) capacity > sizeof(bytes)) {
		return -1;
	}

	android_smoke_context context = { .env = env, .view = view, .ready = -1 };
	if (view != NULL) {
		jclass view_class = (*env)->GetObjectClass(env, view);
		if (view_class == NULL) {
			return -1;
		}
		context.attached = (*env)->GetMethodID(env, view_class, "isAttachedToWindow", "()Z");
		(*env)->DeleteLocalRef(env, view_class);
		if (context.attached == NULL) {
			return -1;
		}
	}
	const scpp_embedded_smoke_host_v1 host = {
		.version = 1, .context = &context, .webview_host_ready = webview_host_ready,
	};
	int32_t status = scpp_embedded_smoke_v1(&host, bytes, (size_t) capacity, &written);
	if ((*env)->ExceptionCheck(env) || written > (size_t) capacity) {
		return -1;
	}
	if (status == 0 && written != 0) {
		(*env)->SetByteArrayRegion(env, destination, 0, (jsize) written, (const jbyte *) bytes);
	}
	if ((*env)->ExceptionCheck(env)) {
		return -1;
	}
	const jint observation[] = { (jint) written, (jint) context.ready, context.calls };
	(*env)->SetIntArrayRegion(env, details, 0, 3, observation);
	return (jint) status;
}
