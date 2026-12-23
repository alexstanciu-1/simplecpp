// Violate only the native final-release precondition in an isolated process.
// A guard must stop the worker before any toolkit destructor runs.
#include <scpp/ui/ui_app_create.hpp>
#include <cstdlib>
#include <exception>
#include <thread>

int main() {
    scpp::ui_app app = scpp::ui::ui_app_create().value();
    std::thread worker([&] {
        if (scpp::ui::ui_app_create().has_value())
            std::_Exit(2);
        std::set_terminate([] { std::_Exit(73); });
        app = {};
        std::_Exit(1);
    });
    worker.join();
}
