        [](unsigned char* dst, unsigned char* src, const unsigned char* live,
           unsigned char* next_live, std::size_t used) noexcept {
            for (std::size_t i = 0; i < used; ++i) {
                if (!live[i]) continue;
                auto* old = reinterpret_cast<entry*>(src + i * sizeof(entry));
                ::new(dst + i * sizeof(entry)) entry(static_cast<entry&&>(*old));
                next_live[i] = 1;
                old->~entry();
            }
        }
