; ModuleID = 'units/f6b72c986d6a02b55fb82be024f700a2ecee3eef6c86357e4fb4a71dcbd828ef.cpp'
source_filename = "units/f6b72c986d6a02b55fb82be024f700a2ecee3eef6c86357e4fb4a71dcbd828ef.cpp"
target datalayout = "e-m:e-p270:32:32-p271:32:32-p272:64:64-i64:64-i128:128-f80:128-n8:16:32:64-S128"
target triple = "x86_64-pc-linux-gnu"

%"struct.scpp::application_control::lifecycle" = type { ptr, ptr }
%"struct.scpp::detail::element_layout" = type { i64, i64, ptr, ptr, ptr, ptr }
%"struct.App::scpp_records::PackageInvoiceItem" = type { %"class.scpp::string", i64, i64 }
%"class.scpp::string" = type { %"union.scpp::string::representation" }
%"union.scpp::string::representation" = type { %"struct.scpp::string::long_form", [8 x i8] }
%"struct.scpp::string::long_form" = type { i8, ptr }
%"struct.App::owner_PackageInvoice" = type { ptr, ptr }
%"struct.scpp::application_control" = type { i32, i32, ptr }
%"struct.App::owner_PackageInvoice::allocation" = type { %"struct.scpp::application_control", %union.anon }
%union.anon = type { %"struct.App::scpp_records::PackageInvoice" }
%"struct.App::scpp_records::PackageInvoice" = type { %"class.scpp::string", %"class.App::scpp_vector_49fdfda705b692b7a22e9d845b06e6b83c7b954cff85951e5dbe4feb5d829f00" }
%"class.App::scpp_vector_49fdfda705b692b7a22e9d845b06e6b83c7b954cff85951e5dbe4feb5d829f00" = type { %"class.scpp::detail::vector_storage" }
%"class.scpp::detail::vector_storage" = type { ptr, ptr, i32, i32 }
%"struct.App::owner_PackageDesk" = type { ptr, ptr }
%"struct.App::scpp_records::PackageDesk" = type { i64, i64, %"class.App::scpp_hash_b46b1638642a45f4afaf82dbbdef7b59d833bd8ddba45d02c907bf7be15bc8b2" }
%"class.App::scpp_hash_b46b1638642a45f4afaf82dbbdef7b59d833bd8ddba45d02c907bf7be15bc8b2" = type { ptr }
%"class.scpp::detail::hash_storage" = type { ptr, ptr, ptr, i64, i64, i64, %"class.scpp::detail::concrete_hash_index" }
%"class.scpp::detail::concrete_hash_index" = type <{ ptr, ptr, i32, i32, i32, i8, [3 x i8] }>
%"struct.scpp::detail::hash_table<scpp::string, App::scpp_records::SoldPackage, App::scpp_hash_b46b1638642a45f4afaf82dbbdef7b59d833bd8ddba45d02c907bf7be15bc8b2_key_policy>::entry" = type { %"class.scpp::string", %"struct.App::scpp_records::SoldPackage" }
%"struct.App::scpp_records::SoldPackage" = type { %"struct.App::scpp_records::PackageQuote" }
%"struct.App::scpp_records::PackageQuote" = type { i64, i64 }

$_ZNK3App74scpp_hash_b46b1638642a45f4afaf82dbbdef7b59d833bd8ddba45d02c907bf7be15bc8b22atERKN4scpp6stringE = comdat any

$_ZN3App20owner_PackageInvoiceD2Ev = comdat any

$_ZN3App20owner_PackageInvoice10allocation13destroy_valueEPN4scpp19application_controlE = comdat any

$_ZN3App20owner_PackageInvoice10allocation18dispose_allocationEPN4scpp19application_controlE = comdat any

$_ZZNK4scpp6detail21vector_element_layoutIN3App12scpp_records18PackageInvoiceItemEEMUlvE_clEvENUlPhPKhmE_8__invokeES7_S9_m = comdat any

$_ZZNK4scpp6detail21vector_element_layoutIN3App12scpp_records18PackageInvoiceItemEEMUlvE_clEvENUlPhS7_mE_8__invokeES7_S7_m = comdat any

$_ZZNK4scpp6detail21vector_element_layoutIN3App12scpp_records18PackageInvoiceItemEEMUlvE_clEvENUlPhmE0_8__invokeES7_m = comdat any

$_ZZNK4scpp6detail21vector_element_layoutIN3App12scpp_records18PackageInvoiceItemEEMUlvE_clEvENUlPhmE_8__invokeES7_m = comdat any

$__clang_call_terminate = comdat any

$_ZNK4scpp6detail10hash_tableINS_6stringEN3App12scpp_records11SoldPackageENS3_85scpp_hash_b46b1638642a45f4afaf82dbbdef7b59d833bd8ddba45d02c907bf7be15bc8b2_key_policyEE6locateERKS2_m = comdat any

$_ZNSt12out_of_rangeC2B8ne180100EPKc = comdat any

$_ZN3App20owner_PackageInvoice10allocation9ops_tableE = comdat any

$_ZN4scpp6detail21vector_element_layoutIN3App12scpp_records18PackageInvoiceItemEEE = comdat any

@.str = private unnamed_addr constant [1 x i8] zeroinitializer, align 1
@_ZN3App20owner_PackageInvoice10allocation9ops_tableE = linkonce_odr dso_local constant %"struct.scpp::application_control::lifecycle" { ptr @_ZN3App20owner_PackageInvoice10allocation13destroy_valueEPN4scpp19application_controlE, ptr @_ZN3App20owner_PackageInvoice10allocation18dispose_allocationEPN4scpp19application_controlE }, comdat, align 8
@_ZN4scpp6detail21vector_element_layoutIN3App12scpp_records18PackageInvoiceItemEEE = linkonce_odr dso_local constant %"struct.scpp::detail::element_layout" { i64 40, i64 8, ptr @_ZZNK4scpp6detail21vector_element_layoutIN3App12scpp_records18PackageInvoiceItemEEMUlvE_clEvENUlPhPKhmE_8__invokeES7_S9_m, ptr @_ZZNK4scpp6detail21vector_element_layoutIN3App12scpp_records18PackageInvoiceItemEEMUlvE_clEvENUlPhS7_mE_8__invokeES7_S7_m, ptr @_ZZNK4scpp6detail21vector_element_layoutIN3App12scpp_records18PackageInvoiceItemEEMUlvE_clEvENUlPhmE0_8__invokeES7_m, ptr @_ZZNK4scpp6detail21vector_element_layoutIN3App12scpp_records18PackageInvoiceItemEEMUlvE_clEvENUlPhmE_8__invokeES7_m }, comdat, align 8
@.str.1 = private unnamed_addr constant [17 x i8] c"hash_missing_key\00", align 1
@_ZTISt12out_of_range = external constant ptr
@_ZTVSt12out_of_range = external unnamed_addr constant { [5 x ptr] }, align 8
@.str.2 = private unnamed_addr constant [5 x i8] c"rail\00", align 1
@.str.3 = private unnamed_addr constant [14 x i8] c"hotel package\00", align 1

; Function Attrs: mustprogress uwtable
define dso_local void @_ZN3App13invoice_item_EN4scpp6stringEl(ptr dead_on_unwind noalias nonnull writable sret(%"struct.App::scpp_records::PackageInvoiceItem") align 8 %0, ptr noundef %1, i64 noundef %2) local_unnamed_addr #0 {
  tail call void @_ZN4scpp6stringC1EPKcl(ptr noundef nonnull align 8 dereferenceable(24) %0, ptr noundef nonnull @.str, i64 noundef 0)
  %4 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoiceItem", ptr %0, i64 0, i32 1
  store i64 1, ptr %4, align 8, !tbaa !5
  %5 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoiceItem", ptr %0, i64 0, i32 2
  store i64 0, ptr %5, align 8, !tbaa !11
  %6 = tail call noundef nonnull align 8 dereferenceable(24) ptr @_ZN4scpp6stringaSEOS0_(ptr noundef nonnull align 8 dereferenceable(24) %0, ptr noundef nonnull align 8 dereferenceable(24) %1) #16
  store i64 %2, ptr %5, align 8, !tbaa !11
  ret void
}

declare void @_ZN4scpp6stringC1EPKcl(ptr noundef nonnull align 8 dereferenceable(24), ptr noundef, i64 noundef) unnamed_addr #1

; Function Attrs: nounwind
declare noundef nonnull align 8 dereferenceable(24) ptr @_ZN4scpp6stringaSEOS0_(ptr noundef nonnull align 8 dereferenceable(24), ptr noundef nonnull align 8 dereferenceable(24)) local_unnamed_addr #2

; Function Attrs: mustprogress uwtable
define dso_local void @_ZN3App21invoice_from_booking_ENS_17owner_PackageDeskEN4scpp6stringE(ptr dead_on_unwind noalias writable sret(%"struct.App::owner_PackageInvoice") align 8 %0, ptr nocapture noundef readonly %1, ptr noundef %2) local_unnamed_addr #0 personality ptr @__gxx_personality_v0 {
  %4 = alloca %"class.scpp::string", align 8
  %5 = alloca %"class.scpp::string", align 8
  %6 = alloca %"class.scpp::string", align 8
  %7 = alloca %"class.scpp::string", align 8
  %8 = alloca %"struct.App::owner_PackageInvoice", align 8
  %9 = alloca %"struct.App::scpp_records::PackageInvoiceItem", align 8
  %10 = alloca %"struct.App::owner_PackageInvoice", align 8
  %11 = alloca %"struct.App::scpp_records::PackageInvoiceItem", align 8
  tail call void @llvm.experimental.noalias.scope.decl(metadata !12)
  tail call void @llvm.memset.p0.i64(ptr noundef nonnull align 8 dereferenceable(16) %0, i8 0, i64 16, i1 false), !alias.scope !12
  %12 = invoke noalias noundef nonnull dereferenceable(64) ptr @_Znwm(i64 noundef 64) #17
          to label %13 unwind label %17, !noalias !12

13:                                               ; preds = %3
  store i32 1, ptr %12, align 8, !tbaa !15, !noalias !12
  %14 = getelementptr inbounds %"struct.scpp::application_control", ptr %12, i64 0, i32 1
  store i32 1, ptr %14, align 4, !tbaa !19, !noalias !12
  %15 = getelementptr inbounds %"struct.scpp::application_control", ptr %12, i64 0, i32 2
  store ptr @_ZN3App20owner_PackageInvoice10allocation9ops_tableE, ptr %15, align 8, !tbaa !20, !noalias !12
  %16 = getelementptr inbounds %"struct.App::owner_PackageInvoice::allocation", ptr %12, i64 0, i32 1
  invoke void @_ZN4scpp6stringC1EPKcl(ptr noundef nonnull align 8 dereferenceable(24) %16, ptr noundef nonnull @.str, i64 noundef 0)
          to label %25 unwind label %19, !noalias !12

17:                                               ; preds = %3
  %18 = landingpad { ptr, i32 }
          cleanup
  br label %23

19:                                               ; preds = %13
  %20 = landingpad { ptr, i32 }
          cleanup
  tail call void @_ZdlPv(ptr noundef nonnull %12) #18, !noalias !12
  br label %23

21:                                               ; preds = %197, %23
  %22 = phi { ptr, i32 } [ %24, %23 ], [ %198, %197 ]
  resume { ptr, i32 } %22

23:                                               ; preds = %19, %17
  %24 = phi { ptr, i32 } [ %20, %19 ], [ %18, %17 ]
  tail call void @_ZN3App20owner_PackageInvoiceD2Ev(ptr noundef nonnull align 8 dereferenceable(16) %0) #16
  br label %21

25:                                               ; preds = %13
  %26 = getelementptr inbounds %"struct.App::owner_PackageInvoice::allocation", ptr %12, i64 0, i32 1, i32 0, i32 1
  store ptr @_ZN4scpp6detail21vector_element_layoutIN3App12scpp_records18PackageInvoiceItemEEE, ptr %26, align 8, !tbaa !21, !noalias !12
  %27 = getelementptr inbounds %"struct.App::owner_PackageInvoice::allocation", ptr %12, i64 0, i32 1, i32 0, i32 1, i32 0, i32 1
  tail call void @llvm.memset.p0.i64(ptr noundef nonnull align 8 dereferenceable(16) %27, i8 0, i64 16, i1 false), !noalias !12
  store ptr %12, ptr %0, align 8, !tbaa !23, !alias.scope !12
  %28 = getelementptr inbounds %"struct.App::owner_PackageInvoice", ptr %0, i64 0, i32 1
  store ptr %16, ptr %28, align 8, !tbaa !25, !alias.scope !12
  %29 = load ptr, ptr %1, align 8, !tbaa !26
  %30 = icmp eq ptr %29, null
  br i1 %30, label %31, label %33

31:                                               ; preds = %25
  invoke void @_ZN4scpp17throw_empty_ownerEv() #19
          to label %32 unwind label %50

32:                                               ; preds = %31
  unreachable

33:                                               ; preds = %25
  %34 = getelementptr inbounds %"struct.App::owner_PackageDesk", ptr %1, i64 0, i32 1
  %35 = load ptr, ptr %34, align 8, !tbaa !28
  %36 = getelementptr inbounds %"struct.App::scpp_records::PackageDesk", ptr %35, i64 0, i32 2
  %37 = load ptr, ptr %36, align 8, !tbaa !29
  %38 = icmp eq ptr %37, null
  br i1 %38, label %196, label %39

39:                                               ; preds = %33
  %40 = tail call noundef ptr @_ZNK4scpp6string4dataEv(ptr noundef nonnull align 8 dereferenceable(24) %2) #16
  %41 = invoke noundef i64 @_ZNK4scpp6string4sizeEv(ptr noundef nonnull align 8 dereferenceable(24) %2)
          to label %45 unwind label %42

42:                                               ; preds = %39
  %43 = landingpad { ptr, i32 }
          catch ptr null
  %44 = extractvalue { ptr, i32 } %43, 0
  tail call void @__clang_call_terminate(ptr %44) #20
  unreachable

45:                                               ; preds = %39
  %46 = tail call noundef i64 @_ZN4scpp6detail17hash_string_bytesEPKcm(ptr noundef %40, i64 noundef %41) #16
  %47 = tail call i64 @_ZNK4scpp6detail10hash_tableINS_6stringEN3App12scpp_records11SoldPackageENS3_85scpp_hash_b46b1638642a45f4afaf82dbbdef7b59d833bd8ddba45d02c907bf7be15bc8b2_key_policyEE6locateERKS2_m(ptr noundef nonnull align 8 dereferenceable(80) %37, ptr noundef nonnull align 8 dereferenceable(24) %2, i64 noundef %46) #16
  %48 = and i64 %47, 4294967295
  %49 = icmp eq i64 %48, 4294967295
  br i1 %49, label %196, label %52

50:                                               ; preds = %31
  %51 = landingpad { ptr, i32 }
          cleanup
  br label %197

52:                                               ; preds = %45
  %53 = load ptr, ptr %1, align 8, !tbaa !26
  %54 = icmp eq ptr %53, null
  br i1 %54, label %64, label %55

55:                                               ; preds = %52
  %56 = load ptr, ptr %34, align 8, !tbaa !28
  %57 = getelementptr inbounds %"struct.App::scpp_records::PackageDesk", ptr %56, i64 0, i32 2
  %58 = invoke { i64, i64 } @_ZNK3App74scpp_hash_b46b1638642a45f4afaf82dbbdef7b59d833bd8ddba45d02c907bf7be15bc8b22atERKN4scpp6stringE(ptr noundef nonnull align 8 dereferenceable(8) %57, ptr noundef nonnull align 8 dereferenceable(24) %2)
          to label %59 unwind label %178

59:                                               ; preds = %55
  %60 = extractvalue { i64, i64 } %58, 0
  %61 = extractvalue { i64, i64 } %58, 1
  %62 = load ptr, ptr %0, align 8, !tbaa !23
  %63 = icmp eq ptr %62, null
  br i1 %63, label %64, label %66

64:                                               ; preds = %59, %52
  invoke void @_ZN4scpp17throw_empty_ownerEv() #19
          to label %65 unwind label %178

65:                                               ; preds = %64
  unreachable

66:                                               ; preds = %59
  %67 = load ptr, ptr %28, align 8, !tbaa !25
  %68 = invoke noundef nonnull align 8 dereferenceable(24) ptr @_ZN4scpp6stringaSERKS0_(ptr noundef nonnull align 8 dereferenceable(24) %67, ptr noundef nonnull align 8 dereferenceable(24) %2)
          to label %69 unwind label %178

69:                                               ; preds = %66
  call void @llvm.lifetime.start.p0(i64 16, ptr nonnull %8) #16
  %70 = load ptr, ptr %0, align 8, !tbaa !23
  store ptr %70, ptr %8, align 8, !tbaa !23
  %71 = getelementptr inbounds %"struct.App::owner_PackageInvoice", ptr %8, i64 0, i32 1
  %72 = load ptr, ptr %28, align 8, !tbaa !25
  store ptr %72, ptr %71, align 8, !tbaa !25
  %73 = icmp eq ptr %70, null
  br i1 %73, label %78, label %74

74:                                               ; preds = %69
  %75 = load i32, ptr %70, align 8, !tbaa !15
  %76 = icmp eq i32 %75, -1
  br i1 %76, label %77, label %80

77:                                               ; preds = %74
  tail call void @llvm.trap()
  unreachable

78:                                               ; preds = %69
  invoke void @_ZN4scpp17throw_empty_ownerEv() #19
          to label %79 unwind label %180

79:                                               ; preds = %78
  unreachable

80:                                               ; preds = %74
  %81 = add nuw i32 %75, 1
  store i32 %81, ptr %70, align 8, !tbaa !15
  tail call void @llvm.experimental.noalias.scope.decl(metadata !31)
  call void @llvm.lifetime.start.p0(i64 24, ptr nonnull %7)
  call void @llvm.lifetime.start.p0(i64 24, ptr nonnull %6) #16, !noalias !31
  invoke void @_ZN4scpp6stringC1EPKcl(ptr noundef nonnull align 8 dereferenceable(24) %6, ptr noundef nonnull @.str.2, i64 noundef 4)
          to label %82 unwind label %182

82:                                               ; preds = %80
  call void @_ZN4scpp6stringC1EOS0_(ptr noundef nonnull align 8 dereferenceable(24) %7, ptr noundef nonnull align 8 dereferenceable(24) %6) #16, !noalias !31
  invoke void @_ZN4scpp6stringC1EPKcl(ptr noundef nonnull align 8 dereferenceable(24) %9, ptr noundef nonnull @.str, i64 noundef 0)
          to label %85 unwind label %83

83:                                               ; preds = %82
  %84 = landingpad { ptr, i32 }
          cleanup
  call void @_ZN4scpp6stringD1Ev(ptr noundef nonnull align 8 dereferenceable(24) %7) #16
  call void @_ZN4scpp6stringD1Ev(ptr noundef nonnull align 8 dereferenceable(24) %6) #16
  call void @llvm.lifetime.end.p0(i64 24, ptr nonnull %6) #16, !noalias !31
  br label %186

85:                                               ; preds = %82
  %86 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoiceItem", ptr %9, i64 0, i32 1
  store i64 1, ptr %86, align 8, !tbaa !5, !alias.scope !34
  %87 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoiceItem", ptr %9, i64 0, i32 2
  store i64 0, ptr %87, align 8, !tbaa !11, !alias.scope !34
  %88 = call noundef nonnull align 8 dereferenceable(24) ptr @_ZN4scpp6stringaSEOS0_(ptr noundef nonnull align 8 dereferenceable(24) %9, ptr noundef nonnull align 8 dereferenceable(24) %7) #16
  store i64 %60, ptr %87, align 8, !tbaa !11, !alias.scope !34
  call void @_ZN4scpp6stringD1Ev(ptr noundef nonnull align 8 dereferenceable(24) %7) #16
  call void @_ZN4scpp6stringD1Ev(ptr noundef nonnull align 8 dereferenceable(24) %6) #16
  call void @llvm.lifetime.end.p0(i64 24, ptr nonnull %6) #16, !noalias !31
  call void @llvm.lifetime.end.p0(i64 24, ptr nonnull %7)
  %89 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoice", ptr %72, i64 0, i32 1, i32 0, i32 2
  %90 = load i32, ptr %89, align 8, !tbaa !37
  %91 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoice", ptr %72, i64 0, i32 1, i32 0, i32 3
  %92 = load i32, ptr %91, align 4, !tbaa !38
  %93 = icmp eq i32 %90, %92
  br i1 %93, label %94, label %98

94:                                               ; preds = %85
  %95 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoice", ptr %72, i64 0, i32 1
  invoke void @_ZN4scpp6detail14vector_storage8grow_oneEv(ptr noundef nonnull align 8 dereferenceable(24) %95)
          to label %96 unwind label %184

96:                                               ; preds = %94
  %97 = load i32, ptr %89, align 8, !tbaa !37
  br label %98

98:                                               ; preds = %85, %96
  %99 = phi i32 [ %97, %96 ], [ %90, %85 ]
  %100 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoice", ptr %72, i64 0, i32 1, i32 0, i32 1
  %101 = load ptr, ptr %100, align 8, !tbaa !39
  %102 = zext i32 %99 to i64
  %103 = mul nuw nsw i64 %102, 40
  %104 = getelementptr inbounds i8, ptr %101, i64 %103
  call void @_ZN4scpp6stringC1EOS0_(ptr noundef nonnull align 8 dereferenceable(24) %104, ptr noundef nonnull align 8 dereferenceable(24) %9) #16
  %105 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoiceItem", ptr %104, i64 0, i32 1
  call void @llvm.memcpy.p0.p0.i64(ptr noundef nonnull align 8 dereferenceable(16) %105, ptr noundef nonnull align 8 dereferenceable(16) %86, i64 16, i1 false)
  %106 = load i32, ptr %89, align 8, !tbaa !37
  %107 = add i32 %106, 1
  store i32 %107, ptr %89, align 8, !tbaa !37
  call void @_ZN4scpp6stringD1Ev(ptr noundef nonnull align 8 dereferenceable(24) %9) #16
  %108 = load i32, ptr %70, align 8, !tbaa !15
  %109 = add i32 %108, -1
  store i32 %109, ptr %70, align 8, !tbaa !15
  %110 = icmp eq i32 %109, 0
  br i1 %110, label %111, label %123

111:                                              ; preds = %98
  %112 = getelementptr inbounds %"struct.scpp::application_control", ptr %70, i64 0, i32 2
  %113 = load ptr, ptr %112, align 8, !tbaa !20
  %114 = load ptr, ptr %113, align 8, !tbaa !40
  call void %114(ptr noundef nonnull %70) #16
  %115 = getelementptr inbounds %"struct.scpp::application_control", ptr %70, i64 0, i32 1
  %116 = load i32, ptr %115, align 4, !tbaa !19
  %117 = add i32 %116, -1
  store i32 %117, ptr %115, align 4, !tbaa !19
  %118 = icmp eq i32 %117, 0
  br i1 %118, label %119, label %123

119:                                              ; preds = %111
  %120 = load ptr, ptr %112, align 8, !tbaa !20
  %121 = getelementptr inbounds %"struct.scpp::application_control::lifecycle", ptr %120, i64 0, i32 1
  %122 = load ptr, ptr %121, align 8, !tbaa !42
  call void %122(ptr noundef nonnull %70) #16
  br label %123

123:                                              ; preds = %98, %111, %119
  call void @llvm.lifetime.end.p0(i64 16, ptr nonnull %8) #16
  call void @llvm.lifetime.start.p0(i64 16, ptr nonnull %10) #16
  %124 = load ptr, ptr %0, align 8, !tbaa !23
  store ptr %124, ptr %10, align 8, !tbaa !23
  %125 = getelementptr inbounds %"struct.App::owner_PackageInvoice", ptr %10, i64 0, i32 1
  %126 = load ptr, ptr %28, align 8, !tbaa !25
  store ptr %126, ptr %125, align 8, !tbaa !25
  %127 = icmp eq ptr %124, null
  br i1 %127, label %132, label %128

128:                                              ; preds = %123
  %129 = load i32, ptr %124, align 8, !tbaa !15
  %130 = icmp eq i32 %129, -1
  br i1 %130, label %131, label %134

131:                                              ; preds = %128
  call void @llvm.trap()
  unreachable

132:                                              ; preds = %123
  invoke void @_ZN4scpp17throw_empty_ownerEv() #19
          to label %133 unwind label %188

133:                                              ; preds = %132
  unreachable

134:                                              ; preds = %128
  %135 = add nuw i32 %129, 1
  store i32 %135, ptr %124, align 8, !tbaa !15
  call void @llvm.experimental.noalias.scope.decl(metadata !43)
  call void @llvm.lifetime.start.p0(i64 24, ptr nonnull %5)
  call void @llvm.lifetime.start.p0(i64 24, ptr nonnull %4) #16, !noalias !43
  invoke void @_ZN4scpp6stringC1EPKcl(ptr noundef nonnull align 8 dereferenceable(24) %4, ptr noundef nonnull @.str.3, i64 noundef 13)
          to label %136 unwind label %190

136:                                              ; preds = %134
  call void @_ZN4scpp6stringC1EOS0_(ptr noundef nonnull align 8 dereferenceable(24) %5, ptr noundef nonnull align 8 dereferenceable(24) %4) #16, !noalias !43
  invoke void @_ZN4scpp6stringC1EPKcl(ptr noundef nonnull align 8 dereferenceable(24) %11, ptr noundef nonnull @.str, i64 noundef 0)
          to label %139 unwind label %137

137:                                              ; preds = %136
  %138 = landingpad { ptr, i32 }
          cleanup
  call void @_ZN4scpp6stringD1Ev(ptr noundef nonnull align 8 dereferenceable(24) %5) #16
  call void @_ZN4scpp6stringD1Ev(ptr noundef nonnull align 8 dereferenceable(24) %4) #16
  call void @llvm.lifetime.end.p0(i64 24, ptr nonnull %4) #16, !noalias !43
  br label %194

139:                                              ; preds = %136
  %140 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoiceItem", ptr %11, i64 0, i32 1
  store i64 1, ptr %140, align 8, !tbaa !5, !alias.scope !46
  %141 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoiceItem", ptr %11, i64 0, i32 2
  store i64 0, ptr %141, align 8, !tbaa !11, !alias.scope !46
  %142 = call noundef nonnull align 8 dereferenceable(24) ptr @_ZN4scpp6stringaSEOS0_(ptr noundef nonnull align 8 dereferenceable(24) %11, ptr noundef nonnull align 8 dereferenceable(24) %5) #16
  store i64 %61, ptr %141, align 8, !tbaa !11, !alias.scope !46
  call void @_ZN4scpp6stringD1Ev(ptr noundef nonnull align 8 dereferenceable(24) %5) #16
  call void @_ZN4scpp6stringD1Ev(ptr noundef nonnull align 8 dereferenceable(24) %4) #16
  call void @llvm.lifetime.end.p0(i64 24, ptr nonnull %4) #16, !noalias !43
  call void @llvm.lifetime.end.p0(i64 24, ptr nonnull %5)
  %143 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoice", ptr %126, i64 0, i32 1, i32 0, i32 2
  %144 = load i32, ptr %143, align 8, !tbaa !37
  %145 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoice", ptr %126, i64 0, i32 1, i32 0, i32 3
  %146 = load i32, ptr %145, align 4, !tbaa !38
  %147 = icmp eq i32 %144, %146
  br i1 %147, label %148, label %152

148:                                              ; preds = %139
  %149 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoice", ptr %126, i64 0, i32 1
  invoke void @_ZN4scpp6detail14vector_storage8grow_oneEv(ptr noundef nonnull align 8 dereferenceable(24) %149)
          to label %150 unwind label %192

150:                                              ; preds = %148
  %151 = load i32, ptr %143, align 8, !tbaa !37
  br label %152

152:                                              ; preds = %139, %150
  %153 = phi i32 [ %151, %150 ], [ %144, %139 ]
  %154 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoice", ptr %126, i64 0, i32 1, i32 0, i32 1
  %155 = load ptr, ptr %154, align 8, !tbaa !39
  %156 = zext i32 %153 to i64
  %157 = mul nuw nsw i64 %156, 40
  %158 = getelementptr inbounds i8, ptr %155, i64 %157
  call void @_ZN4scpp6stringC1EOS0_(ptr noundef nonnull align 8 dereferenceable(24) %158, ptr noundef nonnull align 8 dereferenceable(24) %11) #16
  %159 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoiceItem", ptr %158, i64 0, i32 1
  call void @llvm.memcpy.p0.p0.i64(ptr noundef nonnull align 8 dereferenceable(16) %159, ptr noundef nonnull align 8 dereferenceable(16) %140, i64 16, i1 false)
  %160 = load i32, ptr %143, align 8, !tbaa !37
  %161 = add i32 %160, 1
  store i32 %161, ptr %143, align 8, !tbaa !37
  call void @_ZN4scpp6stringD1Ev(ptr noundef nonnull align 8 dereferenceable(24) %11) #16
  %162 = load i32, ptr %124, align 8, !tbaa !15
  %163 = add i32 %162, -1
  store i32 %163, ptr %124, align 8, !tbaa !15
  %164 = icmp eq i32 %163, 0
  br i1 %164, label %165, label %177

165:                                              ; preds = %152
  %166 = getelementptr inbounds %"struct.scpp::application_control", ptr %124, i64 0, i32 2
  %167 = load ptr, ptr %166, align 8, !tbaa !20
  %168 = load ptr, ptr %167, align 8, !tbaa !40
  call void %168(ptr noundef nonnull %124) #16
  %169 = getelementptr inbounds %"struct.scpp::application_control", ptr %124, i64 0, i32 1
  %170 = load i32, ptr %169, align 4, !tbaa !19
  %171 = add i32 %170, -1
  store i32 %171, ptr %169, align 4, !tbaa !19
  %172 = icmp eq i32 %171, 0
  br i1 %172, label %173, label %177

173:                                              ; preds = %165
  %174 = load ptr, ptr %166, align 8, !tbaa !20
  %175 = getelementptr inbounds %"struct.scpp::application_control::lifecycle", ptr %174, i64 0, i32 1
  %176 = load ptr, ptr %175, align 8, !tbaa !42
  call void %176(ptr noundef nonnull %124) #16
  br label %177

177:                                              ; preds = %152, %165, %173
  call void @llvm.lifetime.end.p0(i64 16, ptr nonnull %10) #16
  br label %196

178:                                              ; preds = %64, %66, %55
  %179 = landingpad { ptr, i32 }
          cleanup
  br label %197

180:                                              ; preds = %78
  %181 = landingpad { ptr, i32 }
          cleanup
  br label %186

182:                                              ; preds = %80
  %183 = landingpad { ptr, i32 }
          cleanup
  br label %186

184:                                              ; preds = %94
  %185 = landingpad { ptr, i32 }
          cleanup
  call void @_ZN4scpp6stringD1Ev(ptr noundef nonnull align 8 dereferenceable(24) %9) #16
  br label %186

186:                                              ; preds = %184, %83, %182, %180
  %187 = phi { ptr, i32 } [ %181, %180 ], [ %185, %184 ], [ %183, %182 ], [ %84, %83 ]
  call void @_ZN3App20owner_PackageInvoiceD2Ev(ptr noundef nonnull align 8 dereferenceable(16) %8) #16
  call void @llvm.lifetime.end.p0(i64 16, ptr nonnull %8) #16
  br label %197

188:                                              ; preds = %132
  %189 = landingpad { ptr, i32 }
          cleanup
  br label %194

190:                                              ; preds = %134
  %191 = landingpad { ptr, i32 }
          cleanup
  br label %194

192:                                              ; preds = %148
  %193 = landingpad { ptr, i32 }
          cleanup
  call void @_ZN4scpp6stringD1Ev(ptr noundef nonnull align 8 dereferenceable(24) %11) #16
  br label %194

194:                                              ; preds = %192, %137, %190, %188
  %195 = phi { ptr, i32 } [ %189, %188 ], [ %193, %192 ], [ %191, %190 ], [ %138, %137 ]
  call void @_ZN3App20owner_PackageInvoiceD2Ev(ptr noundef nonnull align 8 dereferenceable(16) %10) #16
  call void @llvm.lifetime.end.p0(i64 16, ptr nonnull %10) #16
  br label %197

196:                                              ; preds = %33, %177, %45
  ret void

197:                                              ; preds = %178, %186, %194, %50
  %198 = phi { ptr, i32 } [ %51, %50 ], [ %195, %194 ], [ %187, %186 ], [ %179, %178 ]
  call void @_ZN3App20owner_PackageInvoiceD2Ev(ptr noundef nonnull align 8 dereferenceable(16) %0) #16
  br label %21
}

declare i32 @__gxx_personality_v0(...)

; Function Attrs: mustprogress nocallback nofree nosync nounwind willreturn memory(argmem: readwrite)
declare void @llvm.lifetime.start.p0(i64 immarg, ptr nocapture) #3

; Function Attrs: inlinehint mustprogress uwtable
define linkonce_odr dso_local { i64, i64 } @_ZNK3App74scpp_hash_b46b1638642a45f4afaf82dbbdef7b59d833bd8ddba45d02c907bf7be15bc8b22atERKN4scpp6stringE(ptr noundef nonnull align 8 dereferenceable(8) %0, ptr noundef nonnull align 8 dereferenceable(24) %1) local_unnamed_addr #4 comdat align 2 personality ptr @__gxx_personality_v0 {
  %3 = load ptr, ptr %0, align 8, !tbaa !29
  %4 = icmp eq ptr %3, null
  br i1 %4, label %16, label %5

5:                                                ; preds = %2
  %6 = tail call noundef ptr @_ZNK4scpp6string4dataEv(ptr noundef nonnull align 8 dereferenceable(24) %1) #16
  %7 = invoke noundef i64 @_ZNK4scpp6string4sizeEv(ptr noundef nonnull align 8 dereferenceable(24) %1)
          to label %11 unwind label %8

8:                                                ; preds = %5
  %9 = landingpad { ptr, i32 }
          catch ptr null
  %10 = extractvalue { ptr, i32 } %9, 0
  tail call void @__clang_call_terminate(ptr %10) #20
  unreachable

11:                                               ; preds = %5
  %12 = tail call noundef i64 @_ZN4scpp6detail17hash_string_bytesEPKcm(ptr noundef %6, i64 noundef %7) #16
  %13 = tail call i64 @_ZNK4scpp6detail10hash_tableINS_6stringEN3App12scpp_records11SoldPackageENS3_85scpp_hash_b46b1638642a45f4afaf82dbbdef7b59d833bd8ddba45d02c907bf7be15bc8b2_key_policyEE6locateERKS2_m(ptr noundef nonnull align 8 dereferenceable(80) %3, ptr noundef nonnull align 8 dereferenceable(24) %1, i64 noundef %12) #16
  %14 = and i64 %13, 4294967295
  %15 = icmp eq i64 %14, 4294967295
  br i1 %15, label %16, label %21

16:                                               ; preds = %11, %2
  %17 = tail call ptr @__cxa_allocate_exception(i64 16) #16
  invoke void @_ZNSt12out_of_rangeC2B8ne180100EPKc(ptr noundef nonnull align 8 dereferenceable(16) %17, ptr noundef nonnull @.str.1)
          to label %18 unwind label %19

18:                                               ; preds = %16
  tail call void @__cxa_throw(ptr nonnull %17, ptr nonnull @_ZTISt12out_of_range, ptr nonnull @_ZNSt12out_of_rangeD1Ev) #19
  unreachable

19:                                               ; preds = %16
  %20 = landingpad { ptr, i32 }
          cleanup
  tail call void @__cxa_free_exception(ptr %17) #16
  resume { ptr, i32 } %20

21:                                               ; preds = %11
  %22 = getelementptr inbounds %"class.scpp::detail::hash_storage", ptr %3, i64 0, i32 1
  %23 = load ptr, ptr %22, align 8
  %24 = mul nuw nsw i64 %14, 40
  %25 = getelementptr inbounds i8, ptr %23, i64 %24
  %26 = getelementptr inbounds %"struct.scpp::detail::hash_table<scpp::string, App::scpp_records::SoldPackage, App::scpp_hash_b46b1638642a45f4afaf82dbbdef7b59d833bd8ddba45d02c907bf7be15bc8b2_key_policy>::entry", ptr %25, i64 0, i32 1
  %27 = load i64, ptr %26, align 8, !tbaa.struct !49
  %28 = getelementptr inbounds %"struct.scpp::detail::hash_table<scpp::string, App::scpp_records::SoldPackage, App::scpp_hash_b46b1638642a45f4afaf82dbbdef7b59d833bd8ddba45d02c907bf7be15bc8b2_key_policy>::entry", ptr %25, i64 0, i32 1, i32 0, i32 1
  %29 = load i64, ptr %28, align 8, !tbaa.struct !51
  %30 = insertvalue { i64, i64 } poison, i64 %27, 0
  %31 = insertvalue { i64, i64 } %30, i64 %29, 1
  ret { i64, i64 } %31
}

declare noundef nonnull align 8 dereferenceable(24) ptr @_ZN4scpp6stringaSERKS0_(ptr noundef nonnull align 8 dereferenceable(24), ptr noundef nonnull align 8 dereferenceable(24)) local_unnamed_addr #1

; Function Attrs: mustprogress nocallback nofree nosync nounwind willreturn memory(argmem: readwrite)
declare void @llvm.lifetime.end.p0(i64 immarg, ptr nocapture) #3

; Function Attrs: inlinehint mustprogress nounwind uwtable
define linkonce_odr dso_local void @_ZN3App20owner_PackageInvoiceD2Ev(ptr noundef nonnull align 8 dereferenceable(16) %0) unnamed_addr #5 comdat align 2 {
  %2 = load ptr, ptr %0, align 8, !tbaa !23
  %3 = icmp eq ptr %2, null
  br i1 %3, label %20, label %4

4:                                                ; preds = %1
  %5 = load i32, ptr %2, align 8, !tbaa !15
  %6 = add i32 %5, -1
  store i32 %6, ptr %2, align 8, !tbaa !15
  %7 = icmp eq i32 %6, 0
  br i1 %7, label %8, label %20

8:                                                ; preds = %4
  %9 = getelementptr inbounds %"struct.scpp::application_control", ptr %2, i64 0, i32 2
  %10 = load ptr, ptr %9, align 8, !tbaa !20
  %11 = load ptr, ptr %10, align 8, !tbaa !40
  tail call void %11(ptr noundef nonnull %2) #16
  %12 = getelementptr inbounds %"struct.scpp::application_control", ptr %2, i64 0, i32 1
  %13 = load i32, ptr %12, align 4, !tbaa !19
  %14 = add i32 %13, -1
  store i32 %14, ptr %12, align 4, !tbaa !19
  %15 = icmp eq i32 %14, 0
  br i1 %15, label %16, label %20

16:                                               ; preds = %8
  %17 = load ptr, ptr %9, align 8, !tbaa !20
  %18 = getelementptr inbounds %"struct.scpp::application_control::lifecycle", ptr %17, i64 0, i32 1
  %19 = load ptr, ptr %18, align 8, !tbaa !42
  tail call void %19(ptr noundef nonnull %2) #16
  br label %20

20:                                               ; preds = %16, %8, %4, %1
  ret void
}

; Function Attrs: nounwind
declare void @_ZN4scpp6stringD1Ev(ptr noundef nonnull align 8 dereferenceable(24)) unnamed_addr #2

; Function Attrs: nobuiltin allocsize(0)
declare noundef nonnull ptr @_Znwm(i64 noundef) local_unnamed_addr #6

; Function Attrs: nobuiltin nounwind
declare void @_ZdlPv(ptr noundef) local_unnamed_addr #7

; Function Attrs: mustprogress nocallback nofree nounwind willreturn memory(argmem: write)
declare void @llvm.memset.p0.i64(ptr nocapture writeonly, i8, i64, i1 immarg) #8

; Function Attrs: mustprogress nounwind uwtable
define linkonce_odr dso_local void @_ZN3App20owner_PackageInvoice10allocation13destroy_valueEPN4scpp19application_controlE(ptr noundef %0) #9 comdat align 2 {
  %2 = getelementptr inbounds %"struct.App::owner_PackageInvoice::allocation", ptr %0, i64 0, i32 1
  %3 = getelementptr inbounds %"struct.App::owner_PackageInvoice::allocation", ptr %0, i64 0, i32 1, i32 0, i32 1
  tail call void @_ZN4scpp6detail14vector_storageD1Ev(ptr noundef nonnull align 8 dereferenceable(24) %3) #16
  tail call void @_ZN4scpp6stringD1Ev(ptr noundef nonnull align 8 dereferenceable(24) %2) #16
  ret void
}

; Function Attrs: mustprogress nounwind uwtable
define linkonce_odr dso_local void @_ZN3App20owner_PackageInvoice10allocation18dispose_allocationEPN4scpp19application_controlE(ptr noundef %0) #9 comdat align 2 {
  %2 = icmp eq ptr %0, null
  br i1 %2, label %4, label %3

3:                                                ; preds = %1
  tail call void @_ZdlPv(ptr noundef nonnull %0) #18
  br label %4

4:                                                ; preds = %3, %1
  ret void
}

; Function Attrs: nounwind
declare void @_ZN4scpp6detail14vector_storageD1Ev(ptr noundef nonnull align 8 dereferenceable(24)) unnamed_addr #2

; Function Attrs: inlinehint mustprogress uwtable
define linkonce_odr dso_local void @_ZZNK4scpp6detail21vector_element_layoutIN3App12scpp_records18PackageInvoiceItemEEMUlvE_clEvENUlPhPKhmE_8__invokeES7_S9_m(ptr noundef %0, ptr noundef %1, i64 noundef %2) #4 comdat align 2 personality ptr @__gxx_personality_v0 {
  %4 = icmp eq i64 %2, 0
  br i1 %4, label %34, label %5

5:                                                ; preds = %3, %10
  %6 = phi i64 [ %13, %10 ], [ 0, %3 ]
  %7 = mul i64 %6, 40
  %8 = getelementptr inbounds i8, ptr %0, i64 %7
  %9 = getelementptr inbounds i8, ptr %1, i64 %7
  invoke void @_ZN4scpp6stringC1ERKS0_(ptr noundef nonnull align 8 dereferenceable(24) %8, ptr noundef nonnull align 8 dereferenceable(24) %9)
          to label %10 unwind label %15

10:                                               ; preds = %5
  %11 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoiceItem", ptr %8, i64 0, i32 1
  %12 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoiceItem", ptr %9, i64 0, i32 1
  tail call void @llvm.memcpy.p0.p0.i64(ptr noundef nonnull align 8 dereferenceable(16) %11, ptr noundef nonnull align 8 dereferenceable(16) %12, i64 16, i1 false)
  %13 = add nuw i64 %6, 1
  %14 = icmp eq i64 %13, %2
  br i1 %14, label %34, label %5, !llvm.loop !52

15:                                               ; preds = %5
  %16 = landingpad { ptr, i32 }
          catch ptr null
  %17 = extractvalue { ptr, i32 } %16, 0
  %18 = tail call ptr @__cxa_begin_catch(ptr %17) #16
  %19 = icmp eq i64 %6, 0
  br i1 %19, label %26, label %20

20:                                               ; preds = %15, %20
  %21 = phi i64 [ %22, %20 ], [ %6, %15 ]
  %22 = add i64 %21, -1
  %23 = mul i64 %22, 40
  %24 = getelementptr inbounds i8, ptr %0, i64 %23
  tail call void @_ZN4scpp6stringD1Ev(ptr noundef nonnull align 8 dereferenceable(24) %24) #16
  %25 = icmp eq i64 %22, 0
  br i1 %25, label %26, label %20, !llvm.loop !54

26:                                               ; preds = %20, %15
  invoke void @__cxa_rethrow() #19
          to label %33 unwind label %27

27:                                               ; preds = %26
  %28 = landingpad { ptr, i32 }
          cleanup
  invoke void @__cxa_end_catch()
          to label %29 unwind label %30

29:                                               ; preds = %27
  resume { ptr, i32 } %28

30:                                               ; preds = %27
  %31 = landingpad { ptr, i32 }
          catch ptr null
  %32 = extractvalue { ptr, i32 } %31, 0
  tail call void @__clang_call_terminate(ptr %32) #20
  unreachable

33:                                               ; preds = %26
  unreachable

34:                                               ; preds = %10, %3
  ret void
}

; Function Attrs: inlinehint mustprogress nounwind uwtable
define linkonce_odr dso_local void @_ZZNK4scpp6detail21vector_element_layoutIN3App12scpp_records18PackageInvoiceItemEEMUlvE_clEvENUlPhS7_mE_8__invokeES7_S7_m(ptr noundef %0, ptr noundef %1, i64 noundef %2) #5 comdat align 2 {
  %4 = icmp eq i64 %2, 0
  br i1 %4, label %14, label %5

5:                                                ; preds = %3, %5
  %6 = phi i64 [ %12, %5 ], [ 0, %3 ]
  %7 = mul i64 %6, 40
  %8 = getelementptr inbounds i8, ptr %0, i64 %7
  %9 = getelementptr inbounds i8, ptr %1, i64 %7
  tail call void @_ZN4scpp6stringC1EOS0_(ptr noundef nonnull align 8 dereferenceable(24) %8, ptr noundef nonnull align 8 dereferenceable(24) %9) #16
  %10 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoiceItem", ptr %8, i64 0, i32 1
  %11 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoiceItem", ptr %9, i64 0, i32 1
  tail call void @llvm.memcpy.p0.p0.i64(ptr noundef nonnull align 8 dereferenceable(16) %10, ptr noundef nonnull align 8 dereferenceable(16) %11, i64 16, i1 false)
  %12 = add nuw i64 %6, 1
  %13 = icmp eq i64 %12, %2
  br i1 %13, label %14, label %5, !llvm.loop !55

14:                                               ; preds = %5, %3
  ret void
}

; Function Attrs: inlinehint mustprogress nounwind uwtable
define linkonce_odr dso_local void @_ZZNK4scpp6detail21vector_element_layoutIN3App12scpp_records18PackageInvoiceItemEEMUlvE_clEvENUlPhmE0_8__invokeES7_m(ptr noundef %0, i64 noundef %1) #5 comdat align 2 {
  %3 = icmp eq i64 %1, 0
  br i1 %3, label %10, label %4

4:                                                ; preds = %2, %4
  %5 = phi i64 [ %6, %4 ], [ %1, %2 ]
  %6 = add i64 %5, -1
  %7 = mul i64 %6, 40
  %8 = getelementptr inbounds i8, ptr %0, i64 %7
  tail call void @_ZN4scpp6stringD1Ev(ptr noundef nonnull align 8 dereferenceable(24) %8) #16
  %9 = icmp eq i64 %6, 0
  br i1 %9, label %10, label %4, !llvm.loop !56

10:                                               ; preds = %4, %2
  ret void
}

; Function Attrs: inlinehint mustprogress nounwind uwtable
define linkonce_odr dso_local void @_ZZNK4scpp6detail21vector_element_layoutIN3App12scpp_records18PackageInvoiceItemEEMUlvE_clEvENUlPhmE_8__invokeES7_m(ptr noundef %0, i64 noundef %1) #5 comdat align 2 {
  %3 = icmp eq i64 %1, 0
  br i1 %3, label %15, label %4

4:                                                ; preds = %2, %4
  %5 = phi i64 [ %6, %4 ], [ 0, %2 ]
  %6 = add nuw i64 %5, 1
  %7 = mul i64 %6, 40
  %8 = getelementptr inbounds i8, ptr %0, i64 %7
  %9 = mul i64 %5, 40
  %10 = getelementptr inbounds i8, ptr %0, i64 %9
  %11 = tail call noundef nonnull align 8 dereferenceable(24) ptr @_ZN4scpp6stringaSEOS0_(ptr noundef nonnull align 8 dereferenceable(24) %10, ptr noundef nonnull align 8 dereferenceable(24) %8) #16
  %12 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoiceItem", ptr %10, i64 0, i32 1
  %13 = getelementptr inbounds %"struct.App::scpp_records::PackageInvoiceItem", ptr %8, i64 0, i32 1
  tail call void @llvm.memcpy.p0.p0.i64(ptr noundef nonnull align 8 dereferenceable(16) %12, ptr noundef nonnull align 8 dereferenceable(16) %13, i64 16, i1 false)
  %14 = icmp eq i64 %6, %1
  br i1 %14, label %15, label %4, !llvm.loop !57

15:                                               ; preds = %4, %2
  ret void
}

declare ptr @__cxa_begin_catch(ptr) local_unnamed_addr

declare void @__cxa_rethrow() local_unnamed_addr

declare void @__cxa_end_catch() local_unnamed_addr

; Function Attrs: noinline noreturn nounwind uwtable
define linkonce_odr hidden void @__clang_call_terminate(ptr noundef %0) local_unnamed_addr #10 comdat {
  %2 = tail call ptr @__cxa_begin_catch(ptr %0) #16
  tail call void @_ZSt9terminatev() #20
  unreachable
}

declare void @_ZSt9terminatev() local_unnamed_addr

declare void @_ZN4scpp6stringC1ERKS0_(ptr noundef nonnull align 8 dereferenceable(24), ptr noundef nonnull align 8 dereferenceable(24)) unnamed_addr #1

; Function Attrs: mustprogress nocallback nofree nounwind willreturn memory(argmem: readwrite)
declare void @llvm.memcpy.p0.p0.i64(ptr noalias nocapture writeonly, ptr noalias nocapture readonly, i64, i1 immarg) #11

; Function Attrs: nounwind
declare void @_ZN4scpp6stringC1EOS0_(ptr noundef nonnull align 8 dereferenceable(24), ptr noundef nonnull align 8 dereferenceable(24)) unnamed_addr #2

; Function Attrs: noreturn
declare void @_ZN4scpp17throw_empty_ownerEv() local_unnamed_addr #12

; Function Attrs: mustprogress nounwind uwtable
define linkonce_odr dso_local i64 @_ZNK4scpp6detail10hash_tableINS_6stringEN3App12scpp_records11SoldPackageENS3_85scpp_hash_b46b1638642a45f4afaf82dbbdef7b59d833bd8ddba45d02c907bf7be15bc8b2_key_policyEE6locateERKS2_m(ptr noundef nonnull align 8 dereferenceable(80) %0, ptr noundef nonnull align 8 dereferenceable(24) %1, i64 noundef %2) local_unnamed_addr #9 comdat align 2 {
  %4 = getelementptr inbounds %"class.scpp::detail::hash_storage", ptr %0, i64 0, i32 6
  %5 = getelementptr inbounds %"class.scpp::detail::hash_storage", ptr %0, i64 0, i32 6, i32 2
  %6 = trunc i64 %2 to i32
  %7 = lshr i64 %2, 57
  %8 = getelementptr inbounds %"class.scpp::detail::hash_storage", ptr %0, i64 0, i32 6, i32 5
  %9 = getelementptr inbounds %"class.scpp::detail::hash_storage", ptr %0, i64 0, i32 6, i32 1
  %10 = getelementptr inbounds %"class.scpp::detail::hash_storage", ptr %0, i64 0, i32 1
  br label %11

11:                                               ; preds = %70, %3
  %12 = phi i32 [ 0, %3 ], [ %41, %70 ]
  %13 = load i32, ptr %5, align 8, !tbaa !58
  %14 = icmp eq i32 %13, 0
  br i1 %14, label %85, label %15

15:                                               ; preds = %11
  %16 = tail call i32 @llvm.ctpop.i32(i32 %13), !range !60
  %17 = icmp ult i32 %16, 2
  br i1 %17, label %18, label %21

18:                                               ; preds = %15
  %19 = add i32 %13, -1
  %20 = and i32 %19, %6
  br label %25

21:                                               ; preds = %15
  %22 = zext i32 %13 to i64
  %23 = urem i64 %2, %22
  %24 = trunc i64 %23 to i32
  br label %25

25:                                               ; preds = %21, %18
  %26 = phi i32 [ %20, %18 ], [ %24, %21 ]
  %27 = icmp ult i32 %12, %13
  br i1 %27, label %28, label %80

28:                                               ; preds = %25
  %29 = zext i32 %12 to i64
  %30 = zext i32 %26 to i64
  %31 = add nuw nsw i64 %30, %29
  %32 = zext i32 %13 to i64
  %33 = icmp ult i64 %31, %32
  %34 = select i1 %33, i64 0, i64 %32
  %35 = sub nsw i64 %31, %34
  %36 = trunc i64 %35 to i32
  %37 = load ptr, ptr %4, align 8, !tbaa !61
  br label %38

38:                                               ; preds = %60, %28
  %39 = phi i32 [ %12, %28 ], [ %41, %60 ]
  %40 = phi i32 [ %36, %28 ], [ %63, %60 ]
  %41 = add nuw i32 %39, 1
  %42 = zext i32 %40 to i64
  %43 = getelementptr inbounds i8, ptr %37, i64 %42
  %44 = load i8, ptr %43, align 1, !tbaa !62
  %45 = icmp eq i8 %44, -128
  br i1 %45, label %85, label %46

46:                                               ; preds = %38
  %47 = zext i8 %44 to i64
  %48 = icmp eq i64 %7, %47
  br i1 %48, label %49, label %60

49:                                               ; preds = %46
  %50 = load i8, ptr %8, align 4, !tbaa !63
  %51 = load ptr, ptr %9, align 8, !tbaa !64
  switch i8 %50, label %65 [
    i8 1, label %52
    i8 2, label %56
  ]

52:                                               ; preds = %49
  %53 = getelementptr inbounds i8, ptr %51, i64 %42
  %54 = load i8, ptr %53, align 1, !tbaa !62
  %55 = zext i8 %54 to i64
  br label %70

56:                                               ; preds = %49
  %57 = getelementptr inbounds i16, ptr %51, i64 %42
  %58 = load i16, ptr %57, align 2, !tbaa !65
  %59 = zext i16 %58 to i64
  br label %70

60:                                               ; preds = %46
  %61 = add i32 %40, 1
  %62 = icmp eq i32 %61, %13
  %63 = select i1 %62, i32 0, i32 %61
  %64 = icmp eq i32 %41, %13
  br i1 %64, label %85, label %38

65:                                               ; preds = %49
  %66 = getelementptr inbounds i32, ptr %51, i64 %42
  %67 = load i32, ptr %66, align 4, !tbaa !67
  %68 = zext i32 %67 to i64
  %69 = icmp eq i32 %67, -1
  br i1 %69, label %80, label %70

70:                                               ; preds = %52, %56, %65
  %71 = phi i64 [ %68, %65 ], [ %55, %52 ], [ %59, %56 ]
  %72 = load ptr, ptr %10, align 8, !tbaa !68
  %73 = mul nuw nsw i64 %71, 40
  %74 = getelementptr inbounds i8, ptr %72, i64 %73
  %75 = tail call noundef zeroext i1 @_ZN4scppeqERKNS_6stringES2_(ptr noundef nonnull align 8 dereferenceable(24) %74, ptr noundef nonnull align 8 dereferenceable(24) %1) #16
  br i1 %75, label %76, label %11, !llvm.loop !70

76:                                               ; preds = %70
  %77 = zext i32 %40 to i64
  %78 = shl nuw i64 %77, 32
  %79 = or disjoint i64 %78, %71
  br label %85

80:                                               ; preds = %65, %25
  %81 = phi i32 [ %40, %65 ], [ 0, %25 ]
  %82 = zext i32 %81 to i64
  %83 = shl nuw i64 %82, 32
  %84 = or disjoint i64 %83, 4294967295
  br label %85

85:                                               ; preds = %11, %38, %60, %80, %76
  %86 = phi i64 [ %79, %76 ], [ %84, %80 ], [ 4294967295, %60 ], [ 4294967295, %38 ], [ 4294967295, %11 ]
  ret i64 %86
}

; Function Attrs: nounwind
declare noundef zeroext i1 @_ZN4scppeqERKNS_6stringES2_(ptr noundef nonnull align 8 dereferenceable(24), ptr noundef nonnull align 8 dereferenceable(24)) local_unnamed_addr #2

; Function Attrs: nounwind
declare noundef i64 @_ZN4scpp6detail17hash_string_bytesEPKcm(ptr noundef, i64 noundef) local_unnamed_addr #2

; Function Attrs: nounwind
declare noundef ptr @_ZNK4scpp6string4dataEv(ptr noundef nonnull align 8 dereferenceable(24)) local_unnamed_addr #2

declare noundef i64 @_ZNK4scpp6string4sizeEv(ptr noundef nonnull align 8 dereferenceable(24)) local_unnamed_addr #1

declare ptr @__cxa_allocate_exception(i64) local_unnamed_addr

; Function Attrs: mustprogress uwtable
define linkonce_odr hidden void @_ZNSt12out_of_rangeC2B8ne180100EPKc(ptr noundef nonnull align 8 dereferenceable(16) %0, ptr noundef %1) unnamed_addr #0 comdat align 2 {
  tail call void @_ZNSt11logic_errorC2EPKc(ptr noundef nonnull align 8 dereferenceable(16) %0, ptr noundef %1)
  store ptr getelementptr inbounds ({ [5 x ptr] }, ptr @_ZTVSt12out_of_range, i64 0, inrange i32 0, i64 2), ptr %0, align 8, !tbaa !71
  ret void
}

declare void @__cxa_free_exception(ptr) local_unnamed_addr

; Function Attrs: nounwind
declare void @_ZNSt12out_of_rangeD1Ev(ptr noundef nonnull align 8 dereferenceable(16)) unnamed_addr #2

declare void @__cxa_throw(ptr, ptr, ptr) local_unnamed_addr

declare void @_ZNSt11logic_errorC2EPKc(ptr noundef nonnull align 8 dereferenceable(16), ptr noundef) unnamed_addr #1

; Function Attrs: cold noreturn nounwind memory(inaccessiblemem: write)
declare void @llvm.trap() #13

declare void @_ZN4scpp6detail14vector_storage8grow_oneEv(ptr noundef nonnull align 8 dereferenceable(24)) local_unnamed_addr #1

; Function Attrs: nocallback nofree nosync nounwind speculatable willreturn memory(none)
declare i32 @llvm.ctpop.i32(i32) #14

; Function Attrs: nocallback nofree nosync nounwind willreturn memory(inaccessiblemem: readwrite)
declare void @llvm.experimental.noalias.scope.decl(metadata) #15

attributes #0 = { mustprogress uwtable "min-legal-vector-width"="0" "no-trapping-math"="true" "stack-protector-buffer-size"="8" "target-cpu"="x86-64" "target-features"="+cmov,+cx8,+fxsr,+mmx,+sse,+sse2,+x87" "tune-cpu"="generic" }
attributes #1 = { "no-trapping-math"="true" "stack-protector-buffer-size"="8" "target-cpu"="x86-64" "target-features"="+cmov,+cx8,+fxsr,+mmx,+sse,+sse2,+x87" "tune-cpu"="generic" }
attributes #2 = { nounwind "no-trapping-math"="true" "stack-protector-buffer-size"="8" "target-cpu"="x86-64" "target-features"="+cmov,+cx8,+fxsr,+mmx,+sse,+sse2,+x87" "tune-cpu"="generic" }
attributes #3 = { mustprogress nocallback nofree nosync nounwind willreturn memory(argmem: readwrite) }
attributes #4 = { inlinehint mustprogress uwtable "min-legal-vector-width"="0" "no-trapping-math"="true" "stack-protector-buffer-size"="8" "target-cpu"="x86-64" "target-features"="+cmov,+cx8,+fxsr,+mmx,+sse,+sse2,+x87" "tune-cpu"="generic" }
attributes #5 = { inlinehint mustprogress nounwind uwtable "min-legal-vector-width"="0" "no-trapping-math"="true" "stack-protector-buffer-size"="8" "target-cpu"="x86-64" "target-features"="+cmov,+cx8,+fxsr,+mmx,+sse,+sse2,+x87" "tune-cpu"="generic" }
attributes #6 = { nobuiltin allocsize(0) "no-trapping-math"="true" "stack-protector-buffer-size"="8" "target-cpu"="x86-64" "target-features"="+cmov,+cx8,+fxsr,+mmx,+sse,+sse2,+x87" "tune-cpu"="generic" }
attributes #7 = { nobuiltin nounwind "no-trapping-math"="true" "stack-protector-buffer-size"="8" "target-cpu"="x86-64" "target-features"="+cmov,+cx8,+fxsr,+mmx,+sse,+sse2,+x87" "tune-cpu"="generic" }
attributes #8 = { mustprogress nocallback nofree nounwind willreturn memory(argmem: write) }
attributes #9 = { mustprogress nounwind uwtable "min-legal-vector-width"="0" "no-trapping-math"="true" "stack-protector-buffer-size"="8" "target-cpu"="x86-64" "target-features"="+cmov,+cx8,+fxsr,+mmx,+sse,+sse2,+x87" "tune-cpu"="generic" }
attributes #10 = { noinline noreturn nounwind uwtable "no-trapping-math"="true" "stack-protector-buffer-size"="8" "target-cpu"="x86-64" "target-features"="+cmov,+cx8,+fxsr,+mmx,+sse,+sse2,+x87" "tune-cpu"="generic" }
attributes #11 = { mustprogress nocallback nofree nounwind willreturn memory(argmem: readwrite) }
attributes #12 = { noreturn "no-trapping-math"="true" "stack-protector-buffer-size"="8" "target-cpu"="x86-64" "target-features"="+cmov,+cx8,+fxsr,+mmx,+sse,+sse2,+x87" "tune-cpu"="generic" }
attributes #13 = { cold noreturn nounwind memory(inaccessiblemem: write) }
attributes #14 = { nocallback nofree nosync nounwind speculatable willreturn memory(none) }
attributes #15 = { nocallback nofree nosync nounwind willreturn memory(inaccessiblemem: readwrite) }
attributes #16 = { nounwind }
attributes #17 = { builtin allocsize(0) }
attributes #18 = { builtin nounwind }
attributes #19 = { noreturn }
attributes #20 = { noreturn nounwind }

!llvm.linker.options = !{}
!llvm.module.flags = !{!0, !1, !2, !3}
!llvm.ident = !{!4}

!0 = !{i32 1, !"wchar_size", i32 4}
!1 = !{i32 8, !"PIC Level", i32 2}
!2 = !{i32 7, !"PIE Level", i32 2}
!3 = !{i32 7, !"uwtable", i32 2}
!4 = !{!"Ubuntu clang version 18.1.3 (1ubuntu1)"}
!5 = !{!6, !10, i64 24}
!6 = !{!"_ZTSN3App12scpp_records18PackageInvoiceItemE", !7, i64 0, !10, i64 24, !10, i64 32}
!7 = !{!"_ZTSN4scpp6stringE", !8, i64 0}
!8 = !{!"omnipotent char", !9, i64 0}
!9 = !{!"Simple C++ TBAA"}
!10 = !{!"long", !8, i64 0}
!11 = !{!6, !10, i64 32}
!12 = !{!13}
!13 = distinct !{!13, !14, !"_ZN3App20owner_PackageInvoice4makeEv: argument 0"}
!14 = distinct !{!14, !"_ZN3App20owner_PackageInvoice4makeEv"}
!15 = !{!16, !17, i64 0}
!16 = !{!"_ZTSN4scpp19application_controlE", !17, i64 0, !17, i64 4, !18, i64 8}
!17 = !{!"int", !8, i64 0}
!18 = !{!"any pointer", !8, i64 0}
!19 = !{!16, !17, i64 4}
!20 = !{!16, !18, i64 8}
!21 = !{!22, !18, i64 0}
!22 = !{!"_ZTSN4scpp6detail14vector_storageE", !18, i64 0, !18, i64 8, !17, i64 16, !17, i64 20}
!23 = !{!24, !18, i64 0}
!24 = !{!"_ZTSN3App20owner_PackageInvoiceE", !18, i64 0, !18, i64 8}
!25 = !{!24, !18, i64 8}
!26 = !{!27, !18, i64 0}
!27 = !{!"_ZTSN3App17owner_PackageDeskE", !18, i64 0, !18, i64 8}
!28 = !{!27, !18, i64 8}
!29 = !{!30, !18, i64 0}
!30 = !{!"_ZTSN3App74scpp_hash_b46b1638642a45f4afaf82dbbdef7b59d833bd8ddba45d02c907bf7be15bc8b2E", !18, i64 0}
!31 = !{!32}
!32 = distinct !{!32, !33, !"_ZZN3App21invoice_from_booking_ENS_17owner_PackageDeskEN4scpp6stringEENK3$_0clEv: argument 0"}
!33 = distinct !{!33, !"_ZZN3App21invoice_from_booking_ENS_17owner_PackageDeskEN4scpp6stringEENK3$_0clEv"}
!34 = !{!35, !32}
!35 = distinct !{!35, !36, !"_ZN3App13invoice_item_EN4scpp6stringEl: argument 0"}
!36 = distinct !{!36, !"_ZN3App13invoice_item_EN4scpp6stringEl"}
!37 = !{!22, !17, i64 16}
!38 = !{!22, !17, i64 20}
!39 = !{!22, !18, i64 8}
!40 = !{!41, !18, i64 0}
!41 = !{!"_ZTSN4scpp19application_control9lifecycleE", !18, i64 0, !18, i64 8}
!42 = !{!41, !18, i64 8}
!43 = !{!44}
!44 = distinct !{!44, !45, !"_ZZN3App21invoice_from_booking_ENS_17owner_PackageDeskEN4scpp6stringEENK3$_1clEv: argument 0"}
!45 = distinct !{!45, !"_ZZN3App21invoice_from_booking_ENS_17owner_PackageDeskEN4scpp6stringEENK3$_1clEv"}
!46 = !{!47, !44}
!47 = distinct !{!47, !48, !"_ZN3App13invoice_item_EN4scpp6stringEl: argument 0"}
!48 = distinct !{!48, !"_ZN3App13invoice_item_EN4scpp6stringEl"}
!49 = !{i64 0, i64 8, !50, i64 8, i64 8, !50}
!50 = !{!10, !10, i64 0}
!51 = !{i64 0, i64 8, !50}
!52 = distinct !{!52, !53}
!53 = !{!"llvm.loop.mustprogress"}
!54 = distinct !{!54, !53}
!55 = distinct !{!55, !53}
!56 = distinct !{!56, !53}
!57 = distinct !{!57, !53}
!58 = !{!59, !17, i64 16}
!59 = !{!"_ZTSN4scpp6detail19concrete_hash_indexE", !18, i64 0, !18, i64 8, !17, i64 16, !17, i64 20, !17, i64 24, !8, i64 28}
!60 = !{i32 0, i32 33}
!61 = !{!59, !18, i64 0}
!62 = !{!8, !8, i64 0}
!63 = !{!59, !8, i64 28}
!64 = !{!59, !18, i64 8}
!65 = !{!66, !66, i64 0}
!66 = !{!"short", !8, i64 0}
!67 = !{!17, !17, i64 0}
!68 = !{!69, !18, i64 8}
!69 = !{!"_ZTSN4scpp6detail12hash_storageE", !18, i64 0, !18, i64 8, !18, i64 16, !10, i64 24, !10, i64 32, !10, i64 40, !59, i64 48}
!70 = distinct !{!70, !53}
!71 = !{!72, !72, i64 0}
!72 = !{!"vtable pointer", !9, i64 0}
