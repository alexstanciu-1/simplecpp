#include <scpp/entry.hpp>
#include <scpp/output.hpp>

#if defined(SCPP_VECTOR_LEFT) || defined(SCPP_VECTOR_RIGHT)
#include "record_Record.hpp"
#include <scpp_vector_Record.hpp>

namespace Fixture {
static scpp::int64 read_first(scpp_vector_Record& rows) {
    scpp_records::Record row = rows.at(0);
    return row.n;
}

static scpp::int64 exercise_vector() {
    scpp_vector_Record rows;
    scpp_records::Record row{};
    rows.append(row);
    return read_first(rows);
}
}
#endif

int main() {
#ifdef SCPP_VECTOR_LEFT
    scpp::echo_int(Fixture::exercise_vector());
#else
    scpp::echo_int(0);
#endif
#ifdef SCPP_VECTOR_RIGHT
    scpp::echo_int(Fixture::exercise_vector());
#else
    scpp::echo_int(0);
#endif
    return 8;
}
