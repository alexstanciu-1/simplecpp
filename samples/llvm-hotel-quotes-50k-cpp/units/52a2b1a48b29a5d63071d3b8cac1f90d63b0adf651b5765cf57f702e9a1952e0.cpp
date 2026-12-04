// Generated from completed source-owned bodies.
#include <scpp/core/scalars.hpp>
#include <scpp/owner_access.hpp>
#include "1c903acf6ff3f0a503d5d7ccc95a0d8c8f5b3cafd860342394ba363037883940.hpp"
#include "3a76b0702be7497e5e251af622280ad88dc1c51136ccd911a0bf413b99c70cdf.hpp"
#include "4f143743d4e9c58de8886d2ef3a7114f85e50d347f510924955a2ca341d43779.hpp"
#include "52a2b1a48b29a5d63071d3b8cac1f90d63b0adf651b5765cf57f702e9a1952e0.hpp"
#include "7f394b12c8575935874e8a6a65953af3f1b06568a0308a7f244c6a72351cfe34.hpp"
#include "8263c36631d5923da7e27ceec0fc73f0ef67221a6ab6dd6e91b7ce043b117fe0.hpp"
#include "8f1a6b8f626846c56243e1768c5336163721ce071e2330684597570a2c4b56dd.hpp"
#include "97468e1c38a4f7fce7de31accc49d4a9284f8d98ce1a34023a126ff2764b7ead.hpp"
#include "cc056a72ef138f1956fd4c40722289c50dc2e99c17bac4ae07ab5ec9008a8cd3.hpp"
#include "cee575a5de2567b2dac3bf1168b93f67168e81d3706a6ad14332ff4522b0c5d5.hpp"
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
::scpp::int64 quote_a_([[maybe_unused]] scpp_records::Stay var_stay_0)
{
	[[maybe_unused]] owner_HotelOffer var_best_1 = {};
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_17_0 = var_stay_0; owner_HotelOffer argument_17_1 = var_best_1; return harbor_offer_(static_cast<scpp_records::Stay&&>(argument_17_0), static_cast<owner_HotelOffer&&>(argument_17_1)); }());
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_26_0 = var_stay_0; owner_HotelOffer argument_26_1 = var_best_1; return beach_offer_(static_cast<scpp_records::Stay&&>(argument_26_0), static_cast<owner_HotelOffer&&>(argument_26_1)); }());
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_35_0 = var_stay_0; owner_HotelOffer argument_35_1 = var_best_1; return old_town_offer_(static_cast<scpp_records::Stay&&>(argument_35_0), static_cast<owner_HotelOffer&&>(argument_35_1)); }());
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_44_0 = var_stay_0; owner_HotelOffer argument_44_1 = var_best_1; return market_offer_(static_cast<scpp_records::Stay&&>(argument_44_0), static_cast<owner_HotelOffer&&>(argument_44_1)); }());
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_53_0 = var_stay_0; owner_HotelOffer argument_53_1 = var_best_1; return quayside_offer_(static_cast<scpp_records::Stay&&>(argument_53_0), static_cast<owner_HotelOffer&&>(argument_53_1)); }());
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_62_0 = var_stay_0; owner_HotelOffer argument_62_1 = var_best_1; return marina_offer_(static_cast<scpp_records::Stay&&>(argument_62_0), static_cast<owner_HotelOffer&&>(argument_62_1)); }());
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_71_0 = var_stay_0; owner_HotelOffer argument_71_1 = var_best_1; return station_offer_(static_cast<scpp_records::Stay&&>(argument_71_0), static_cast<owner_HotelOffer&&>(argument_71_1)); }());
	var_best_1 = ([&]() -> owner_HotelOffer { scpp_records::Stay argument_80_0 = var_stay_0; owner_HotelOffer argument_80_1 = var_best_1; return airport_offer_(static_cast<scpp_records::Stay&&>(argument_80_0), static_cast<owner_HotelOffer&&>(argument_80_1)); }());
	return ([&]() -> scpp::int64 { scpp::int64 argument_88_0 = ([&]() -> scpp::int64 { const auto binary_left = ([&]() -> scpp::int64 { const auto binary_left = (var_best_1)->nightlyCents; const auto binary_right = (var_stay_0).nights; return (binary_left * binary_right); }()); const auto binary_right = 100LL; return (binary_left + binary_right); }()); scpp::int64 argument_88_1 = (var_stay_0).member; return discounted_(argument_88_0, argument_88_1); }());
}
}
