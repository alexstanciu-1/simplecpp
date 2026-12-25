// Immutable, static lifetime. A null callback selects the trivial byte operation.
// copy must clean up its constructed prefix if it throws. move constructs into
// fresh storage and leaves live moved-from objects. erase shifts by assignment.
struct element_layout {
    size_t width, alignment;
    void (*copy)(const element_layout*, unsigned char*, const unsigned char*, size_t);
    void (*move)(const element_layout*, unsigned char*, unsigned char*, size_t) noexcept;
    void (*destroy)(const element_layout*, unsigned char*, size_t) noexcept;
    void (*shift_left)(const element_layout*, unsigned char*, size_t) noexcept;
    // Discard physical storage without retiring a transferred logical value.
    void (*release)(const element_layout*, unsigned char*, size_t, bool) noexcept = nullptr;

    void discard(unsigned char* data, size_t count, bool assigning = false) const noexcept {
        if (release) release(this, data, count, assigning);
        else if (destroy) destroy(this, data, count);
    }
};

static_assert(sizeof(element_layout) == 7 * sizeof(void*));
