    // Compiler-owned copied value; empty construction never invokes the element constructor.
    union { value_type value; unsigned char empty[sizeof(value_type)]; };
    bool active = false;
    iteration_output() noexcept : empty{} {}
    iteration_output(const iteration_output&) = delete;
    iteration_output& operator=(const iteration_output&) = delete;
    iteration_output(iteration_output&& other) noexcept : empty{} {
        if (other.active) { ::new (::scpp::detail::collection_slot{&value}) value_type(static_cast<value_type&&>(other.value)); active = true; other.finish_transfer(); }
    }
    ~iteration_output() { if (active) value.~value_type(); }
    void finish_transfer() noexcept {
        []<class T>(T& moved) noexcept {
            if constexpr (requires { moved.scpp_escape_end_transport(); }) moved.scpp_escape_end_transport();
            else moved.~T();
        }(value);
        active = false;
    }
    void publish(const value_type& selected) {
        if (!active) {
            ::new (::scpp::detail::collection_slot{&value}) value_type(selected);
            active = true;
            return;
        }
        []<class T>(T& current, const T& source) {
            if constexpr (__is_nothrow_constructible(T, const T&) && __is_nothrow_assignable(T&, const T&)) {
                current = source;
            } else {
                iteration_output replacement;
                ::new (::scpp::detail::collection_slot{&replacement.value}) T(source);
                replacement.active = true;
                current = static_cast<T&&>(replacement.value);
                replacement.finish_transfer();
            }
        }(value, selected);
    }
};
