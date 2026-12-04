// Generated from completed source-owned bodies.
#include <scpp/core/scalars.hpp>
#include <scpp/owner_access.hpp>
#include <scpp/string/type.hpp>
#include "4124f567268e638886d4a87403fbb2b0eb0d329f7ceb7f769eeb726102ba9470.hpp"
#include "60179ab6dd2e6fbd585e04c34a52706aea626b5485ce6af10a1a733a35cf6f32.hpp"
#include "d4dc68299204b8e8015c325636591ddc2d1909e96d4c5ce9dfa83a92f1a1dd32.hpp"
#include "dc7ab24a341e0de84f33f9da94fca918b98fe88aef8741893651d179b93f0163.hpp"
#include "e5c2678763cc3062291a0999b8b203079c3a9dcbab5f45b738160891d7052dbb.hpp"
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
scpp_records::Area riverside_area_();
scpp_records::Hotel riverside_house_hotel_();
scpp_records::Hotel riverside_inn_hotel_();
scpp_records::Hotel riverside_lodge_hotel_();
scpp_records::Hotel riverside_retreat_hotel_();
scpp_records::Hotel riverside_suites_hotel_();
scpp_records::Hotel riverside_terrace_hotel_();
scpp_records::Area riverside_area_()
{
	[[maybe_unused]] scpp_records::Area var_area_0 = {};
	(var_area_0).name = scpp::string{"Riverside", 9};
	(var_area_0).peakSeasonSupplementCents = 803LL;
	(var_area_0).shoulderSeasonSupplementCents = 395LL;
	return var_area_0;
}

scpp_records::Hotel riverside_terrace_hotel_()
{
	[[maybe_unused]] scpp_records::Hotel var_hotel_0 = {};
	(var_hotel_0).name = scpp::string{"Riverside Terrace", 17};
	(var_hotel_0).baseNightlyCents = 9027LL;
	(var_hotel_0).peakSeasonPremiumCents = 0LL;
	(var_hotel_0).shoulderSeasonPremiumCents = 0LL;
	(var_hotel_0).longStayMinimumNights = 5LL;
	(var_hotel_0).longStayDiscountCents = 231LL;
	(var_hotel_0).shoulderPromotionNights = 4LL;
	(var_hotel_0).shoulderPromotionDiscountCents = 195LL;
	return var_hotel_0;
}

scpp_records::Hotel riverside_lodge_hotel_()
{
	[[maybe_unused]] scpp_records::Hotel var_hotel_0 = {};
	(var_hotel_0).name = scpp::string{"Riverside Lodge", 15};
	(var_hotel_0).baseNightlyCents = 9102LL;
	(var_hotel_0).peakSeasonPremiumCents = 45LL;
	(var_hotel_0).shoulderSeasonPremiumCents = 8LL;
	(var_hotel_0).longStayMinimumNights = 6LL;
	(var_hotel_0).longStayDiscountCents = 243LL;
	(var_hotel_0).shoulderPromotionNights = 3LL;
	(var_hotel_0).shoulderPromotionDiscountCents = 164LL;
	return var_hotel_0;
}

scpp_records::Hotel riverside_inn_hotel_()
{
	[[maybe_unused]] scpp_records::Hotel var_hotel_0 = {};
	(var_hotel_0).name = scpp::string{"Riverside Inn", 13};
	(var_hotel_0).baseNightlyCents = 9177LL;
	(var_hotel_0).peakSeasonPremiumCents = 90LL;
	(var_hotel_0).shoulderSeasonPremiumCents = 16LL;
	(var_hotel_0).longStayMinimumNights = 7LL;
	(var_hotel_0).longStayDiscountCents = 255LL;
	(var_hotel_0).shoulderPromotionNights = 4LL;
	(var_hotel_0).shoulderPromotionDiscountCents = 131LL;
	return var_hotel_0;
}

scpp_records::Hotel riverside_suites_hotel_()
{
	[[maybe_unused]] scpp_records::Hotel var_hotel_0 = {};
	(var_hotel_0).name = scpp::string{"Riverside Suites", 16};
	(var_hotel_0).baseNightlyCents = 9252LL;
	(var_hotel_0).peakSeasonPremiumCents = 135LL;
	(var_hotel_0).shoulderSeasonPremiumCents = 24LL;
	(var_hotel_0).longStayMinimumNights = 5LL;
	(var_hotel_0).longStayDiscountCents = 267LL;
	(var_hotel_0).shoulderPromotionNights = 4LL;
	(var_hotel_0).shoulderPromotionDiscountCents = 101LL;
	return var_hotel_0;
}

scpp_records::Hotel riverside_house_hotel_()
{
	[[maybe_unused]] scpp_records::Hotel var_hotel_0 = {};
	(var_hotel_0).name = scpp::string{"Riverside House", 15};
	(var_hotel_0).baseNightlyCents = 9327LL;
	(var_hotel_0).peakSeasonPremiumCents = 180LL;
	(var_hotel_0).shoulderSeasonPremiumCents = 32LL;
	(var_hotel_0).longStayMinimumNights = 6LL;
	(var_hotel_0).longStayDiscountCents = 279LL;
	(var_hotel_0).shoulderPromotionNights = 3LL;
	(var_hotel_0).shoulderPromotionDiscountCents = 70LL;
	return var_hotel_0;
}

scpp_records::Hotel riverside_retreat_hotel_()
{
	[[maybe_unused]] scpp_records::Hotel var_hotel_0 = {};
	(var_hotel_0).name = scpp::string{"Riverside Retreat", 17};
	(var_hotel_0).baseNightlyCents = 9402LL;
	(var_hotel_0).peakSeasonPremiumCents = 225LL;
	(var_hotel_0).shoulderSeasonPremiumCents = 40LL;
	(var_hotel_0).longStayMinimumNights = 7LL;
	(var_hotel_0).longStayDiscountCents = 291LL;
	(var_hotel_0).shoulderPromotionNights = 3LL;
	(var_hotel_0).shoulderPromotionDiscountCents = 212LL;
	return var_hotel_0;
}

owner_HotelOffer riverside_offer_([[maybe_unused]] scpp_records::Stay var_stay_0, [[maybe_unused]] owner_HotelOffer var_best_1)
{
	[[maybe_unused]] scpp_records::Area var_area_2 = riverside_area_();
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_431_0 = var_stay_0; scpp_records::Area argument_431_1 = var_area_2; scpp_records::Hotel argument_431_2 = riverside_terrace_hotel_(); owner_HotelOffer argument_431_3 = var_best_1; return consider_hotel_(static_cast<scpp_records::Stay&&>(argument_431_0), static_cast<scpp_records::Area&&>(argument_431_1), static_cast<scpp_records::Hotel&&>(argument_431_2), static_cast<owner_HotelOffer&&>(argument_431_3)); }());
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_446_0 = var_stay_0; scpp_records::Area argument_446_1 = var_area_2; scpp_records::Hotel argument_446_2 = riverside_lodge_hotel_(); owner_HotelOffer argument_446_3 = var_best_1; return consider_hotel_(static_cast<scpp_records::Stay&&>(argument_446_0), static_cast<scpp_records::Area&&>(argument_446_1), static_cast<scpp_records::Hotel&&>(argument_446_2), static_cast<owner_HotelOffer&&>(argument_446_3)); }());
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_461_0 = var_stay_0; scpp_records::Area argument_461_1 = var_area_2; scpp_records::Hotel argument_461_2 = riverside_inn_hotel_(); owner_HotelOffer argument_461_3 = var_best_1; return consider_hotel_(static_cast<scpp_records::Stay&&>(argument_461_0), static_cast<scpp_records::Area&&>(argument_461_1), static_cast<scpp_records::Hotel&&>(argument_461_2), static_cast<owner_HotelOffer&&>(argument_461_3)); }());
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_476_0 = var_stay_0; scpp_records::Area argument_476_1 = var_area_2; scpp_records::Hotel argument_476_2 = riverside_suites_hotel_(); owner_HotelOffer argument_476_3 = var_best_1; return consider_hotel_(static_cast<scpp_records::Stay&&>(argument_476_0), static_cast<scpp_records::Area&&>(argument_476_1), static_cast<scpp_records::Hotel&&>(argument_476_2), static_cast<owner_HotelOffer&&>(argument_476_3)); }());
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_491_0 = var_stay_0; scpp_records::Area argument_491_1 = var_area_2; scpp_records::Hotel argument_491_2 = riverside_house_hotel_(); owner_HotelOffer argument_491_3 = var_best_1; return consider_hotel_(static_cast<scpp_records::Stay&&>(argument_491_0), static_cast<scpp_records::Area&&>(argument_491_1), static_cast<scpp_records::Hotel&&>(argument_491_2), static_cast<owner_HotelOffer&&>(argument_491_3)); }());
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_506_0 = var_stay_0; scpp_records::Area argument_506_1 = var_area_2; scpp_records::Hotel argument_506_2 = riverside_retreat_hotel_(); owner_HotelOffer argument_506_3 = var_best_1; return consider_hotel_(static_cast<scpp_records::Stay&&>(argument_506_0), static_cast<scpp_records::Area&&>(argument_506_1), static_cast<scpp_records::Hotel&&>(argument_506_2), static_cast<owner_HotelOffer&&>(argument_506_3)); }());
	return var_best_1;
}
}
