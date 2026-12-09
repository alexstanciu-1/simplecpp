    bool live_has(const @k@& key) const;
    @count@ live_count() const;
    @weak_owner@ lock_entry(const @k@& key);
    @count@ prune_expired();
    bool live_next(@count@& position, @count@ limit, @weak_owner@& value, @k@* key) const;
    bool live_next_key(@count@& position, @count@ limit, @k@& key) const;
