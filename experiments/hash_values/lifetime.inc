struct copy_failure {};
struct alignas(64) tracked {
    static inline int live = 0;
    static inline int copies_left = -1;
    int id;
    explicit tracked(int id = 0) : id(id) { ++live; }
    tracked(const tracked& other) : id(other.id) {
        if (copies_left == 0) throw copy_failure{};
        if (copies_left > 0) --copies_left;
        ++live;
    }
    tracked(tracked&& other) noexcept : id(other.id) { other.id=-1; ++live; }
    tracked& operator=(tracked&& other) noexcept { id=other.id; other.id=-1; return *this; }
    ~tracked() { --live; }
};
