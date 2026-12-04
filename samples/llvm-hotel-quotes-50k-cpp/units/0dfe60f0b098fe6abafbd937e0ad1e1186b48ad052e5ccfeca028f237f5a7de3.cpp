// Generated from completed source-owned bodies.
#include <scpp/entry.hpp>
SCPP_REQUIRE_ENTRY_TARGET(31);

#include <scpp/carriers.hpp>
#include <scpp/carriers/result_or_false_int64.hpp>
#include <scpp/core/scalars.hpp>
#include <scpp/filesystem/fs_exists.hpp>
#include <scpp/filesystem/fs_is_dir.hpp>
#include <scpp/filesystem/fs_is_file.hpp>
#include <scpp/filesystem/fs_mkdir.hpp>
#include <scpp/filesystem/fs_rename.hpp>
#include <scpp/filesystem/fs_rmdir.hpp>
#include <scpp/output.hpp>
#include <scpp/owner_access.hpp>
#include <scpp/php/file_get_contents.hpp>
#include <scpp/php/file_put_contents.hpp>
#include <scpp/php/scandir.hpp>
#include <scpp/php/string.hpp>
#include <scpp/php/unlink.hpp>
#include <scpp/string/type.hpp>
#include <scpp/vectors.hpp>
#include "5f509d20386321b2933feeddb25a57a8586e6d85f35bdff1b6a2b88cf3e24a90.hpp"
#include "74142ac4b786ca17afa5d353f4ea229eca78418349bfbd4249c650b9e8338bc6.hpp"
#include "d2e8d8bb52b9626e224d79e91473d7d2a7f39f15126ad8bca89e7ce1f8bfdb5c.hpp"
#include "eafa24bb78b75add4ffd989f41a4be8413a41c47c3db87decc7e590a0a53f055.hpp"
namespace App {
using namespace ::scpp::types;
using namespace ::scpp::php;
#ifndef SCPP_OWNER_61f83b346c66b5bae16c820205c10e5c795b101ab2ca7b4914c423c9ec00a449_DECL
#define SCPP_OWNER_61f83b346c66b5bae16c820205c10e5c795b101ab2ca7b4914c423c9ec00a449_DECL
namespace scpp_records {
struct QuoteSheet;
}
struct owner_QuoteSheet {
	struct allocation;
	::scpp::application_control* ptr{};
	scpp_records::QuoteSheet* view{};
	owner_QuoteSheet() noexcept = default;
	static owner_QuoteSheet make();
	static owner_QuoteSheet require(owner_QuoteSheet value);
	explicit operator bool() const noexcept { return ptr != nullptr; }
	scpp_records::QuoteSheet* operator->() const;
	owner_QuoteSheet(const owner_QuoteSheet& other) noexcept;
	owner_QuoteSheet(owner_QuoteSheet&& other) noexcept : ptr(other.ptr), view(other.view) { other.ptr = nullptr; other.view = nullptr; }
	owner_QuoteSheet& operator=(owner_QuoteSheet other) noexcept {
		auto* old = ptr;
		auto* old_view = view;
		ptr = other.ptr;
		view = other.view;
		other.ptr = old;
		other.view = old_view;
		return *this;
	}
	~owner_QuoteSheet();
};
struct weak_QuoteSheet {
	::scpp::application_control* ptr{};
	scpp_records::QuoteSheet* view{};
	weak_QuoteSheet() noexcept = default;
	explicit weak_QuoteSheet(const owner_QuoteSheet& owner) noexcept : ptr(owner.ptr), view(owner.view) { retain(); }
	weak_QuoteSheet(const weak_QuoteSheet& other) noexcept : ptr(other.ptr), view(other.view) { retain(); }
	weak_QuoteSheet(weak_QuoteSheet&& other) noexcept : ptr(other.ptr), view(other.view) { other.ptr = nullptr; other.view = nullptr; }
	weak_QuoteSheet& operator=(weak_QuoteSheet other) noexcept {
		auto* old = ptr;
		auto* old_view = view;
		ptr = other.ptr;
		view = other.view;
		other.ptr = old;
		other.view = old_view;
		return *this;
	}
	void retain() noexcept;
	bool is_empty() const noexcept { return ptr == nullptr; }
	owner_QuoteSheet lock() const noexcept;
	~weak_QuoteSheet();
};

#endif
#ifndef SCPP_OWNER_61f83b346c66b5bae16c820205c10e5c795b101ab2ca7b4914c423c9ec00a449_DEF
#define SCPP_OWNER_61f83b346c66b5bae16c820205c10e5c795b101ab2ca7b4914c423c9ec00a449_DEF
struct owner_QuoteSheet::allocation : ::scpp::application_control {
	using payload_type = scpp_records::QuoteSheet;
	union { payload_type value; };
	allocation() : ::scpp::application_control(ops_table), value{} {}
	~allocation() {} // The last strong owner ends the active union member's lifetime.
	static void destroy_value(::scpp::application_control* control) noexcept {
		static_cast<allocation*>(control)->value.~payload_type();
	}
	static void dispose_allocation(::scpp::application_control* control) noexcept {
		delete static_cast<allocation*>(control);
	}
	static inline constexpr lifecycle ops_table{destroy_value, dispose_allocation};
};
inline owner_QuoteSheet owner_QuoteSheet::make() {
	owner_QuoteSheet result;
	auto* storage = new allocation();
	result.ptr = storage;
	result.view = &storage->value;
	return result;
}


inline scpp_records::QuoteSheet* owner_QuoteSheet::operator->() const {
	if (!ptr) ::scpp::throw_empty_owner();
	return view;
}
inline owner_QuoteSheet owner_QuoteSheet::require(owner_QuoteSheet value) { if (!value.ptr) ::scpp::throw_empty_owner(); return value; }

inline owner_QuoteSheet::owner_QuoteSheet(const owner_QuoteSheet& other) noexcept : ptr(other.ptr), view(other.view) {
	if (ptr) ptr->retain_strong();
}
inline owner_QuoteSheet::~owner_QuoteSheet() { if (ptr) ptr->release_strong(); }
inline void weak_QuoteSheet::retain() noexcept { if (ptr) ptr->retain_weak(); }
inline owner_QuoteSheet weak_QuoteSheet::lock() const noexcept {
	owner_QuoteSheet result;
	if (ptr && ptr->count) {
		ptr->retain_strong();
		result.ptr = ptr;
		result.view = view;
	}
	return result;
}
inline weak_QuoteSheet::~weak_QuoteSheet() { if (ptr) ptr->release_weak(); }
#endif
int scpp_entry_body()
{
	if (!::scpp::fs::is_dir(scpp::string{"requests", 8})) {
		[[maybe_unused]] owner_QuoteSheet var_sheet_0 = owner_QuoteSheet::make();
		if (([&]() -> scpp::bool_t { const auto binary_left = ([&]() -> scpp::int64 { scpp::string argument_18_0 = requested_rate_(); owner_QuoteSheet argument_18_1 = var_sheet_0; return price_request_(static_cast<scpp::string&&>(argument_18_0), static_cast<owner_QuoteSheet&&>(argument_18_1)); }()); const auto binary_right = 0LL; return (binary_left != binary_right); }())) {
			return 2;
		}
		scpp::echo_string(quote_text_(var_sheet_0));
		return 0;
	}
	[[maybe_unused]] scpp::result_or_false_vector_string var_listing_1 = ::scpp::php::scandir(scpp::string{"requests", 8});
	if (!(var_listing_1).has_value() || ::scpp::fs::exists(scpp::string{"reports", 7}) || !::scpp::fs::mkdir(scpp::string{"reports.pending", 15})) {
		return 1;
	}
	[[maybe_unused]] scpp::vector_string var_names_2 = (var_listing_1).value();
	[[maybe_unused]] scpp::vector_string var_created_3 = scpp::vector_string{};
	[[maybe_unused]] scpp::int64 var_status_4 = 0;
	[[maybe_unused]] scpp::int64 var_i_5 = 0;
	while (([&]() -> scpp::bool_t { const auto binary_left = var_i_5; const auto binary_right = (var_names_2).size(); return (binary_left < binary_right); }())) {
		[[maybe_unused]] scpp::string var_name_6 = (var_names_2).at(var_i_5);
		var_i_5 = (var_i_5 + 1LL);
		[[maybe_unused]] scpp::string var_source_7 = (scpp::string{"requests/", 9} + var_name_6);
		if (!::scpp::fs::is_file(var_source_7)) {
			continue;
		}
		[[maybe_unused]] scpp::result_or_false_string var_bytes_8 = ::scpp::php::file_get_contents(var_source_7);
		if (!(var_bytes_8).has_value()) {
			var_status_4 = 1LL;
			break;
		}
		[[maybe_unused]] owner_QuoteSheet var_report_9 = owner_QuoteSheet::make();
		var_status_4 = ([&]() -> scpp::int64 { scpp::string argument_188_0 = trim((var_bytes_8).value()); owner_QuoteSheet argument_188_1 = var_report_9; return price_request_(static_cast<scpp::string&&>(argument_188_0), static_cast<owner_QuoteSheet&&>(argument_188_1)); }());
		if ((var_status_4 != 0LL)) {
			break;
		}
		[[maybe_unused]] scpp::string var_dest_10 = (scpp::string{"reports.pending/", 16} + var_name_6);
		(var_created_3).append(var_dest_10);
		if (!(([&]() { const auto argument_226_0 = var_dest_10; const auto argument_226_1 = quote_text_(var_report_9); return ::scpp::php::file_put_contents(argument_226_0, argument_226_1); }())).has_value()) {
			var_status_4 = 1LL;
			break;
		}
	}
	if (([&]() -> scpp::bool_t { const auto binary_left = var_status_4; const auto binary_right = 0LL; return (binary_left == binary_right); }()) && ::scpp::fs::rename(scpp::string{"reports.pending", 15}, scpp::string{"reports", 7})) {
		return 0;
	}
	var_i_5 = 0LL;
	while (([&]() -> scpp::bool_t { const auto binary_left = var_i_5; const auto binary_right = (var_created_3).size(); return (binary_left < binary_right); }())) {
		::scpp::php::unlink((var_created_3).at(var_i_5));
		var_i_5 = (var_i_5 + 1LL);
	}
	::scpp::fs::rmdir(scpp::string{"reports.pending", 15});
	if (([&]() -> scpp::bool_t { const auto binary_left = var_status_4; const auto binary_right = 0LL; return (binary_left == binary_right); }())) {
		return 1;
	}
	return scpp::entry_exit_checked(var_status_4);
}
}
