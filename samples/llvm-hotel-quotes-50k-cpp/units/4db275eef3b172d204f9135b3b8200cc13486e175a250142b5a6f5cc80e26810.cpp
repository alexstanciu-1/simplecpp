// Generated from completed source-owned bodies.
#include <scpp/core/scalars.hpp>
#include <scpp/owner_access.hpp>
#include "0bfafd20ac4d7e2eb5538bb3f04fc3f2a283f69684c2243f558efe01fb091515.hpp"
#include "4db275eef3b172d204f9135b3b8200cc13486e175a250142b5a6f5cc80e26810.hpp"
#include "5b632579fb543bfba6ce80ef1f9d0bc3ed98a75a9a2f0c1bb471ad88ed1d0daa.hpp"
#include "7f71f8b21c1cfeda6159bd38c4a80418b075b3cca0b7445b89fd353c2472ca42.hpp"
#include "97468e1c38a4f7fce7de31accc49d4a9284f8d98ce1a34023a126ff2764b7ead.hpp"
#include "a4dce49908ef63b71835845b64044893114a97612da935195863df52302e43db.hpp"
#include "b987fc4e8925e4cee842d6c9d54730a7b8aec439f47c0f33af49ba6bed1fb958.hpp"
#include "d113ea563994ff4bd349b9a05458456b57d149115a4f938bd854e65d2b6db530.hpp"
#include "d99bc45178b4886e98e6c9e0ca9ab0acd51bc528a3655273537f8f1e0a207ed2.hpp"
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
::scpp::int64 quote_b_([[maybe_unused]] scpp_records::Stay var_stay_0)
{
	[[maybe_unused]] owner_HotelOffer var_best_1 = {};
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_17_0 = var_stay_0; owner_HotelOffer argument_17_1 = var_best_1; return garden_offer_(static_cast<scpp_records::Stay&&>(argument_17_0), static_cast<owner_HotelOffer&&>(argument_17_1)); }());
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_26_0 = var_stay_0; owner_HotelOffer argument_26_1 = var_best_1; return riverside_offer_(static_cast<scpp_records::Stay&&>(argument_26_0), static_cast<owner_HotelOffer&&>(argument_26_1)); }());
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_35_0 = var_stay_0; owner_HotelOffer argument_35_1 = var_best_1; return hill_offer_(static_cast<scpp_records::Stay&&>(argument_35_0), static_cast<owner_HotelOffer&&>(argument_35_1)); }());
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_44_0 = var_stay_0; owner_HotelOffer argument_44_1 = var_best_1; return square_offer_(static_cast<scpp_records::Stay&&>(argument_44_0), static_cast<owner_HotelOffer&&>(argument_44_1)); }());
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_53_0 = var_stay_0; owner_HotelOffer argument_53_1 = var_best_1; return lakeside_offer_(static_cast<scpp_records::Stay&&>(argument_53_0), static_cast<owner_HotelOffer&&>(argument_53_1)); }());
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_62_0 = var_stay_0; owner_HotelOffer argument_62_1 = var_best_1; return park_offer_(static_cast<scpp_records::Stay&&>(argument_62_0), static_cast<owner_HotelOffer&&>(argument_62_1)); }());
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_71_0 = var_stay_0; owner_HotelOffer argument_71_1 = var_best_1; return village_offer_(static_cast<scpp_records::Stay&&>(argument_71_0), static_cast<owner_HotelOffer&&>(argument_71_1)); }());
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_80_0 = var_stay_0; owner_HotelOffer argument_80_1 = var_best_1; return orchard_offer_(static_cast<scpp_records::Stay&&>(argument_80_0), static_cast<owner_HotelOffer&&>(argument_80_1)); }());
	return ([&]() -> scpp::int64 { scpp::int64 argument_88_0 = ([&]() -> scpp::int64 { const auto binary_left = ([&]() -> scpp::int64 { const auto binary_left = (var_best_1)->nightlyCents; const auto binary_right = (var_stay_0).nights; return (binary_left * binary_right); }()); const auto binary_right = 100LL; return (binary_left + binary_right); }()); scpp::int64 argument_88_1 = (var_stay_0).member; return discounted_(argument_88_0, argument_88_1); }());
}
}
