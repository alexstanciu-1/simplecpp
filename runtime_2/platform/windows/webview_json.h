#ifndef SCPP_WEBVIEW_JSON_H
#define SCPP_WEBVIEW_JSON_H

#include <roapi.h>
#include <windows.data.json.h>

typedef __x_ABI_CWindows_CData_CJson_CIJsonValue json_value;
typedef __x_ABI_CWindows_CData_CJson_CIJsonObject json_object;
typedef __x_ABI_CWindows_CData_CJson_CIJsonValueStatics json_factory;

static WCHAR *wide(const char *text, int count)
{
    if (!count) return calloc(1, sizeof(WCHAR));
    int size = MultiByteToWideChar(CP_UTF8, MB_ERR_INVALID_CHARS, text, count, NULL, 0);
    if (!size) return NULL;
    WCHAR *out = calloc((size_t)size + 1, sizeof(WCHAR));
    if (out && MultiByteToWideChar(CP_UTF8, MB_ERR_INVALID_CHARS, text, count, out, size)) return out;
    free(out);
    return NULL;
}

static char *utf8(const WCHAR *text)
{
    if (!text) return NULL;
    int size = WideCharToMultiByte(CP_UTF8, WC_ERR_INVALID_CHARS, text, -1, NULL, 0, NULL, NULL);
    if (!size) return NULL;
    char *out = malloc((size_t)size);
    if (out && WideCharToMultiByte(CP_UTF8, WC_ERR_INVALID_CHARS, text, -1, out, size, NULL, NULL)) return out;
    free(out);
    return NULL;
}

static HSTRING string_of(const WCHAR *text)
{
    HSTRING result = NULL;
    if (text) WindowsCreateString(text, (UINT32)wcslen(text), &result);
    return result;
}

static json_value *json_read(const WCHAR *text, BOOL literal)
{
    static const IID iid = {0x5f6b544a, 0x2f53, 0x48e1, {0x91, 0xa3, 0xf7, 0x8b, 0x50, 0xa6, 0x34, 0x5c}};
    if (!text) return NULL;
    HSTRING type = string_of(L"Windows.Data.Json.JsonValue");
    json_factory *factory = NULL;
    json_value *value = NULL;
    if (SUCCEEDED(RoGetActivationFactory(type, &iid, (void **)&factory))) {
        HSTRING input = string_of(text);
        if (input || !*text) {
            if (literal) factory->lpVtbl->CreateStringValue(factory, input, &value);
            else factory->lpVtbl->Parse(factory, input, &value);
        }
        WindowsDeleteString(input);
        factory->lpVtbl->Release(factory);
    }
    WindowsDeleteString(type);
    return value;
}

static char *json_write(json_value *value)
{
    if (!value) return NULL;
    HSTRING text = NULL;
    char *bytes = NULL;
    if (SUCCEEDED(value->lpVtbl->Stringify(value, &text))) bytes = utf8(WindowsGetStringRawBuffer(text, NULL));
    WindowsDeleteString(text);
    value->lpVtbl->Release(value);
    return bytes;
}

char *scpp_webview_host_normalize_json(const char *text, int64_t count)
{
    if (count < 1 || count > INT_MAX || memchr(text, 0, (size_t)count)) return NULL;
    WCHAR *input = wide(text, (int)count);
    json_value *value = json_read(input, FALSE);
    free(input);
    return json_write(value);
}

static char *quote(const char *text)
{
    WCHAR *input = wide(text, -1);
    json_value *value = json_read(input, TRUE);
    free(input);
    return json_write(value);
}

char *scpp_webview_host_error_json(const char *code, const char *message)
{
    char *key = quote(code), *body = quote(message);
    char *text = NULL;
    if (key && body) {
        size_t size = strlen(key) + strlen(body) + 32;
        text = malloc(size);
        if (text) snprintf(text, size, "{\"code\":%s,\"message\":%s}", key, body);
    }
    free(key);
    free(body);
    return text;
}

void scpp_webview_host_text_drop(char *text) { free(text); }

#endif
