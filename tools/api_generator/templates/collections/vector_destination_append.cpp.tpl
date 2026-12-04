struct @helper@ final {
    static void append(@vector@& target, @parameters@) {
        if (target.storage_.size() < target.storage_.capacity()) {
            ::new (::scpp::detail::collection_slot{target.storage_.fresh_slot(sizeof(@element@))}) @element@{@inputs@};
            target.storage_.finish_append();
            return;
        }
        target.append({@inputs@});
    }
};
