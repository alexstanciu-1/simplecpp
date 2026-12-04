// Generated from completed source-owned bodies.
#include <scpp/core/scalars.hpp>
#include <scpp/owner_access.hpp>
#include <scpp/string/type.hpp>
#include "4db275eef3b172d204f9135b3b8200cc13486e175a250142b5a6f5cc80e26810.hpp"
#include "52a2b1a48b29a5d63071d3b8cac1f90d63b0adf651b5765cf57f702e9a1952e0.hpp"
#include "5f509d20386321b2933feeddb25a57a8586e6d85f35bdff1b6a2b88cf3e24a90.hpp"
#include "dc7ab24a341e0de84f33f9da94fca918b98fe88aef8741893651d179b93f0163.hpp"
#include "eafa24bb78b75add4ffd989f41a4be8413a41c47c3db87decc7e590a0a53f055.hpp"
#include "fda4c6b9f26766fb079d2bd0f258c68f426f38051a7b3146923de6bbe5c77ede.hpp"
namespace App {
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
::scpp::int64 price_request_([[maybe_unused]] ::scpp::string var_request_0, [[maybe_unused]] owner_QuoteSheet var_sheet_1)
{
	[[maybe_unused]] scpp_records::Stay var_stay_2 = {};
	if (((var_request_0 == scpp::string{"discounted", 10}))) {
		(var_stay_2).member = 1LL;
	}
	else if (((var_request_0 == scpp::string{"weekend", 7}))) {
		(var_stay_2).nights = 2LL;
		(var_stay_2).season = 1LL;
	}
	else if (((var_request_0 != scpp::string{"standard", 8}))) {
		return 2LL;
	}
	(var_sheet_1)->a = quote_a_(var_stay_2);
	(var_sheet_1)->b = quote_b_(var_stay_2);
	(var_sheet_1)->c = quote_c_(var_stay_2);
	return 0LL;
}
}
