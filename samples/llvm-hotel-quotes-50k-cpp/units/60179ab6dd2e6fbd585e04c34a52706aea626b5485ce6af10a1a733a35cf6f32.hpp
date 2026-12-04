// Generated inline record layout.
#pragma once
#include <scpp/string/type.hpp>
#include <scpp/core/scalars.hpp>
namespace App {
namespace scpp_records {
struct Hotel {
	::scpp::string name{};
	::scpp::int64 baseNightlyCents{};
	::scpp::int64 peakSeasonPremiumCents{};
	::scpp::int64 shoulderSeasonPremiumCents{};
	::scpp::int64 longStayMinimumNights{};
	::scpp::int64 longStayDiscountCents{};
	::scpp::int64 shoulderPromotionNights{};
	::scpp::int64 shoulderPromotionDiscountCents{};
};
}

}
