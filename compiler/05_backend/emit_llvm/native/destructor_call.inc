// An escaping source exception terminates at the destructor boundary.
extern "C" void scpp_destructor_call(void (*body)(void*), void* receiver) noexcept {
    body(receiver);
}
