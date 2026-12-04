    @count@ size() const;
    bool_t empty() const noexcept;
    void clear() noexcept;
    bool_t remove(@count@ index);
    bool_t has(@count@ index) const noexcept;
    void append(@e@ value);
    @e@ at(@count@ index) const;
    void set(@count@ index, @e@ value);
    // Compiler traversal API: caller keeps this wrapper alive; no element references escape.
    @e@& iteration_reference(@count@ index);
    @e@& @checked_slot@(@count@ index) & { return iteration_reference(index); }
