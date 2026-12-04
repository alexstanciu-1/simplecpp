// Generated from completed source-owned bodies.
#include <scpp/core/scalars.hpp>
#include <scpp/owner_access.hpp>
#include <scpp/string/type.hpp>
#include "4124f567268e638886d4a87403fbb2b0eb0d329f7ceb7f769eeb726102ba9470.hpp"
#include "60179ab6dd2e6fbd585e04c34a52706aea626b5485ce6af10a1a733a35cf6f32.hpp"
#include "d4dc68299204b8e8015c325636591ddc2d1909e96d4c5ce9dfa83a92f1a1dd32.hpp"
#include "dc7ab24a341e0de84f33f9da94fca918b98fe88aef8741893651d179b93f0163.hpp"
#include "fcdf7bf2a1b901970494fd5f6f62c8680d43fd90fd7ac44c9004589c15a32e9a.hpp"
namespace App {
#ifndef SCPP_OWNER_6d883d760c4657721b4b598fc4cdd36129b5b251812e18ae34c2fe6085dff3b3_DECL
#define SCPP_OWNER_6d883d760c4657721b4b598fc4cdd36129b5b251812e18ae34c2fe6085dff3b3_DECL
namespace scpp_records {
struct HotelOffer;
}
struct owner_HotelOffer {
	struct allocation;
	::scpp::application_control* ptr{};
	scpp_records::HotelOffer* view{};
	owner_HotelOffer() noexcept = default;
	static owner_HotelOffer make();
	explicit operator bool() const noexcept { return ptr != nullptr; }
	scpp_records::HotelOffer* operator->() const;
	owner_HotelOffer(const owner_HotelOffer& other) noexcept;
	owner_HotelOffer(owner_HotelOffer&& other) noexcept : ptr(other.ptr), view(other.view) { other.ptr = nullptr; other.view = nullptr; }
	owner_HotelOffer& operator=(owner_HotelOffer other) noexcept {
		auto* old = ptr;
		auto* old_view = view;
		ptr = other.ptr;
		view = other.view;
		other.ptr = old;
		other.view = old_view;
		return *this;
	}
	~owner_HotelOffer();
};
struct weak_HotelOffer {
	::scpp::application_control* ptr{};
	scpp_records::HotelOffer* view{};
	weak_HotelOffer() noexcept = default;
	explicit weak_HotelOffer(const owner_HotelOffer& owner) noexcept : ptr(owner.ptr), view(owner.view) { retain(); }
	weak_HotelOffer(const weak_HotelOffer& other) noexcept : ptr(other.ptr), view(other.view) { retain(); }
	weak_HotelOffer(weak_HotelOffer&& other) noexcept : ptr(other.ptr), view(other.view) { other.ptr = nullptr; other.view = nullptr; }
	weak_HotelOffer& operator=(weak_HotelOffer other) noexcept {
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
	owner_HotelOffer lock() const noexcept;
	~weak_HotelOffer();
};

#endif
#ifndef SCPP_OWNER_6d883d760c4657721b4b598fc4cdd36129b5b251812e18ae34c2fe6085dff3b3_DEF
#define SCPP_OWNER_6d883d760c4657721b4b598fc4cdd36129b5b251812e18ae34c2fe6085dff3b3_DEF
struct owner_HotelOffer::allocation : ::scpp::application_control {
	using payload_type = scpp_records::HotelOffer;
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
inline owner_HotelOffer owner_HotelOffer::make() {
	owner_HotelOffer result;
	auto* storage = new allocation();
	result.ptr = storage;
	result.view = &storage->value;
	return result;
}


inline scpp_records::HotelOffer* owner_HotelOffer::operator->() const {
	if (!ptr) ::scpp::throw_empty_owner();
	return view;
}

inline owner_HotelOffer::owner_HotelOffer(const owner_HotelOffer& other) noexcept : ptr(other.ptr), view(other.view) {
	if (ptr) ptr->retain_strong();
}
inline owner_HotelOffer::~owner_HotelOffer() { if (ptr) ptr->release_strong(); }
inline void weak_HotelOffer::retain() noexcept { if (ptr) ptr->retain_weak(); }
inline owner_HotelOffer weak_HotelOffer::lock() const noexcept {
	owner_HotelOffer result;
	if (ptr && ptr->count) {
		ptr->retain_strong();
		result.ptr = ptr;
		result.view = view;
	}
	return result;
}
inline weak_HotelOffer::~weak_HotelOffer() { if (ptr) ptr->release_weak(); }
#endif
owner_HotelOffer consider_hotel_([[maybe_unused]] scpp_records::Stay var_stay_0, [[maybe_unused]] scpp_records::Area var_area_1, [[maybe_unused]] scpp_records::Hotel var_hotel_2, [[maybe_unused]] owner_HotelOffer var_best_3)
{
	[[maybe_unused]] scpp::int64 var_nightly_4 = (var_hotel_2).baseNightlyCents;
	if (([&]() -> scpp::bool_t { const auto binary_left = (var_stay_0).season; const auto binary_right = 2LL; return (binary_left == binary_right); }())) {
		var_nightly_4 = ([&]() -> scpp::int64 { const auto binary_left = ([&]() -> scpp::int64 { const auto binary_left = var_nightly_4; const auto binary_right = (var_area_1).peakSeasonSupplementCents; return (binary_left + binary_right); }()); const auto binary_right = (var_hotel_2).peakSeasonPremiumCents; return (binary_left + binary_right); }());
	}
	else if (([&]() -> scpp::bool_t { const auto binary_left = (var_stay_0).season; const auto binary_right = 1LL; return (binary_left == binary_right); }())) {
		var_nightly_4 = ([&]() -> scpp::int64 { const auto binary_left = ([&]() -> scpp::int64 { const auto binary_left = var_nightly_4; const auto binary_right = (var_area_1).shoulderSeasonSupplementCents; return (binary_left + binary_right); }()); const auto binary_right = (var_hotel_2).shoulderSeasonPremiumCents; return (binary_left + binary_right); }());
	}
	if (([&]() -> scpp::bool_t { const auto binary_left = (var_stay_0).nights; const auto binary_right = (var_hotel_2).longStayMinimumNights; return (binary_left >= binary_right); }())) {
		var_nightly_4 = ([&]() -> scpp::int64 { const auto binary_left = var_nightly_4; const auto binary_right = (var_hotel_2).longStayDiscountCents; return (binary_left - binary_right); }());
	}
	if (([&]() -> scpp::bool_t { const auto binary_left = (var_stay_0).season; const auto binary_right = 1LL; return (binary_left == binary_right); }()) && ([&]() -> scpp::bool_t { const auto binary_left = (var_stay_0).nights; const auto binary_right = (var_hotel_2).shoulderPromotionNights; return (binary_left == binary_right); }())) {
		var_nightly_4 = ([&]() -> scpp::int64 { const auto binary_left = var_nightly_4; const auto binary_right = (var_hotel_2).shoulderPromotionDiscountCents; return (binary_left - binary_right); }());
	}
	if ((!static_cast<bool>(var_best_3)) || ([&]() -> scpp::bool_t { const auto binary_left = var_nightly_4; const auto binary_right = (var_best_3)->nightlyCents; return (binary_left < binary_right); }())) {
		var_best_3 = owner_HotelOffer::make();
		(var_best_3)->areaName = (var_area_1).name;
		(var_best_3)->hotelName = (var_hotel_2).name;
		(var_best_3)->nightlyCents = var_nightly_4;
	}
	return var_best_3;
}
}
