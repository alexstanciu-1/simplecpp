template<@params@>
class application_hash {
protected:
    using storage = Storage;
    Storage* storage_ = nullptr;
public:
    application_hash() noexcept = default;
    ~application_hash() { delete storage_; }
    application_hash(const application_hash& other) : storage_(other.storage_ ? new Storage(*other.storage_) : nullptr) {}
    application_hash(application_hash&& other) noexcept : storage_(other.storage_) { other.storage_ = nullptr; }
    application_hash& operator=(const application_hash& other) {
        if (this != &other) {
            application_hash copy(other);
            auto* previous = storage_;
            storage_ = copy.storage_;
            copy.storage_ = previous;
        }
        return *this;
    }
    application_hash& operator=(application_hash&& other) noexcept {
        if (this != &other) {
            delete storage_;
            storage_ = other.storage_;
            other.storage_ = nullptr;
        }
        return *this;
    }
@declarations@
};
@definitions@
