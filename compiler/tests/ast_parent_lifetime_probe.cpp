#include "native_models.hpp"
#include "native_owner_probe.hpp"
#include <cassert>
#include <stdexcept>
static_assert(!has_native_payload<decltype(App::makeTree_(0))>);

int main() {
 using namespace App;
 for(int cycle=0;cycle<32;++cycle) {
  // Two source slots; only one is replaced. Readers retain roots, never sessions.
  auto unchanged=makeTree_(100);auto current=makeTree_(200);
  auto reused=unchanged;auto old_reader=current;
  owner_watch old_observer(current), unchanged_observer(unchanged);
  auto retained_child=child_(old_reader);owner_watch child_observer(retained_child);
  auto source=sourceOf_(old_reader);owner_watch source_observer(source);
  assert(read_(asNode_(unchanged))==6 && !getParent_(asNode_(unchanged)));
  auto before=retained_child.use_count();
  auto root_retain_count=old_reader.use_count();
  auto parent=getParent_(retained_child);
  assert(old_reader.use_count()==root_retain_count+1);
  assert(parent.identity()==old_reader.identity() && startOf_(parent)==0 && endOf_(parent)==5);
  assert(capability_(parent)==6 && capability_(retained_child)==-1);
  assert(startOf_(retained_child)==4 && endOf_(retained_child)==5);
  parent={};
  assert(retained_child.use_count()==before && old_reader.use_count()==root_retain_count);
  current=makeTree_(300);
  assert(current.identity()!=old_reader.identity() && reused.identity()==unchanged.identity());
  assert(child_(reused).identity()==child_(unchanged).identity());
  assert(sourceOf_(reused).identity()==sourceOf_(unchanged).identity());
  auto inner=inner_(old_reader);auto grandchild=leftOf_(inner);
  auto locked_inner=getParent_(grandchild);
  assert(locked_inner.identity()==inner.identity());
  assert(getParent_(locked_inner).identity()==old_reader.identity());
  assert(startOf_(locked_inner)==0 && endOf_(locked_inner)==3);
  assert(startOf_(grandchild)==0 && endOf_(grandchild)==1);
  assert(stampOf_(sourceOf_(current))==300 && stampOf_(sourceOf_(old_reader))==200);
  assert(capability_(asNode_(current))==6 && capability_(asNode_(old_reader))==6);
  // Source attachment creates live backlinks before the unpublished candidate fails.
  auto surviving_child=makeNode_(4);
  owner_watch surviving_observer(surviving_child);
  auto current_identity=current.identity();auto reused_identity=reused.identity();
  owner_watch<decltype(makeAddition_())> abandoned;
  try {
   auto candidate=makeAddition_();
   attach_(candidate,surviving_child,makeNode_(0));
   assert(getParent_(surviving_child).identity()==candidate.identity());
   abandoned.reset(candidate);throw std::runtime_error("candidate failure");
  } catch(const std::runtime_error&) {}
  assert(!abandoned.lock() && !getParent_(surviving_child));
  assert(surviving_observer.lock() && read_(surviving_child)==4);
  assert(current.identity()==current_identity && reused.identity()==reused_identity);
  assert(read_(asNode_(current))==6 && read_(asNode_(reused))==6);
  surviving_child={};assert(!surviving_observer.lock());
  old_reader={};assert(!old_observer.lock());
  assert(!getParent_(retained_child) && read_(retained_child)==3);
  assert(!getParent_(locked_inner)); // Holding a parent does not retain its ancestors.
  assert(getParent_(grandchild).identity()==locked_inner.identity());
  inner={};locked_inner={};assert(!getParent_(grandchild));
  // A source snapshot outlives its tree without keeping that tree alive.
  assert(stampOf_(source)==200 && source_observer.lock());
  source={};assert(!source_observer.lock());
  retained_child={};assert(!child_observer.lock());grandchild={};
  unchanged={};assert(unchanged_observer.lock());
  reused={};assert(!unchanged_observer.lock());
  // A locked parent independently retains its payload until the lock is released.
  auto child=child_(current);auto lock=getParent_(child);owner_watch watch(lock);
  current={};assert(watch.lock() && getParent_(child));
  lock={};assert(!watch.lock() && !getParent_(child));
  child={};
 }
 // All observer handles have now gone: Valgrind also checks allocation release.
}
