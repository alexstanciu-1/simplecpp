class @type@ final {
    struct storage;
    storage* data_ = nullptr;
    // The reference provider keeps its private pointer within the published value extent.
    [[maybe_unused]] unsigned char reserved_[@size@ - sizeof(storage*)]{};
    storage& writable();
public:
    @type@() noexcept = default;
    ~@type@();
    @type@(const @type@&);
    @type@(@type@&&) noexcept;
    @type@& operator=(const @type@&);
    @type@& operator=(@type@&&) noexcept;
@methods@};
