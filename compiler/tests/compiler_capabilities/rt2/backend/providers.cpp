#include "generic_storage.hpp"
#include "sequence.hpp"
#include "compact_buffer.hpp"
#include "inline_buffer.hpp"
#include "buffer_record.hpp"
#include "position.hpp"

#include <cassert>

extern "C" int64_t g_key_equal_word(const void *, const void *) noexcept;
extern "C" int64_t g_key_hash_word(const void *) noexcept;
extern "C" void SCPP_POSITION(const scpp_generic::descriptor *, scpp_generic::equal_fn, scpp_generic::hash_fn,
	const scpp_ir::sequence_layout *, const void *, const void *, void *);

static int hashes, equals;

static int64_t other_hash(const void *) noexcept
{
	++hashes;
	return 3;
}

static int64_t other_equal(const void *, const void *) noexcept
{
	++equals;
	return 1;
}

int main()
{
	using namespace scpp_ir;
	const scpp_generic::descriptor word{8, 8, scpp_generic::copy<int64_t>, scpp_generic::drop<int64_t>, nullptr};
	const record_field fields[] = {{0, &buffer_owner<int64_t>::layout, 0, 0}, {8, &buffer_owner<int64_t>::layout, 0, 0}};
	const buffer_record_layout layout{{16, 8, nullptr, nullptr, nullptr, nullptr}, fields, nullptr, 2};
	sparse::Header header{};
	unsigned char controls[31];
	int64_t rows[30]{};
	header.limit = 15;
	header.live = 1;
	header.data = reinterpret_cast<unsigned char *>(rows);
	header.ctrl = controls;
	sparse::init_controls(controls, 15);
	int64_t key = 9, out = -1;
	const auto hash = g_key_hash_word(&key);
	const auto start = (hash >> 7) & 15;
	const auto slot = start == 15 ? 0 : start;
	sparse::mark(header, slot, hash & 127);
	rows[slot * 2] = key;
	SCPP_POSITION(&word, g_key_equal_word, g_key_hash_word, &layout.range, &key, &header, &out);
	assert(out == slot + 1);
	rows[slot * 2] = -1;
	SCPP_POSITION(&word, g_key_equal_word, g_key_hash_word, &layout.range, &key, &header, &out);
	assert(out == 0);

	// Each mismatched identity must dispatch through the supplied callbacks.
	SCPP_POSITION(&word, other_equal, g_key_hash_word, &layout.range, &key, &header, &out);
	assert(out == slot + 1 && equals == 1);
	sparse::init_controls(controls, 15);
	sparse::mark(header, 0, 3);
	rows[0] = key;
	SCPP_POSITION(&word, g_key_equal_word, other_hash, &layout.range, &key, &header, &out);
	assert(out == 1 && hashes == 1);
	rows[0] = -1;
	SCPP_POSITION(&word, other_equal, other_hash, &layout.range, &key, &header, &out);
	assert(out == 1 && hashes == 2 && equals == 2);
}
