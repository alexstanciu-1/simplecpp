extern "C" void scpp_buffer_bytes(unsigned char* dst, const unsigned char* src, size_t bytes) noexcept {
    scpp_ir::buffer_bytes(dst, src, bytes);
}
