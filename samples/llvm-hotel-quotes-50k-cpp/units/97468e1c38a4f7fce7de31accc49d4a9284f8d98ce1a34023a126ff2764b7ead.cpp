// Generated from completed source-owned bodies.
#include <scpp/core/scalars.hpp>
#include "97468e1c38a4f7fce7de31accc49d4a9284f8d98ce1a34023a126ff2764b7ead.hpp"
namespace App {
::scpp::int64 discounted_([[maybe_unused]] ::scpp::int64 var_cents_0, [[maybe_unused]] ::scpp::int64 var_member_1)
{
	if (var_member_1 > 0LL) {
		[[maybe_unused]] scpp::int64 var_discount_2 = 500;
		if (var_cents_0 <= var_discount_2) {
			return 0LL;
		}
		return (var_cents_0 - var_discount_2);
	}
	return var_cents_0;
}
}
