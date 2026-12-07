import { lazy, Suspense } from "react";
import {
  createBrowserRouter,
  Navigate,
  Outlet,
  RouterProvider,
} from "react-router-dom";

import { AuthProvider, useAuth } from "./auth/AuthContext";
import { CustomerAuthProvider } from "./auth/CustomerAuthContext";
import { CustomerProtectedRoute } from "./components/customer/CustomerProtectedRoute";
import { AdminAuthProvider } from "./auth/AdminAuthContext";
import { AdminProtectedRoute } from "./components/admin/AdminProtectedRoute";
import { AdminErrorPage } from "./components/admin/AdminErrorPage";
import { Toaster } from "react-hot-toast";

const AdminLayout = lazy(() => import("./layouts/AdminLayout"));
const AdminLogin = lazy(() => import("./pages/admin/AdminLogin"));
const AdminDashboard = lazy(() => import("./pages/admin/AdminDashboard"));
const AdminMerchants = lazy(() => import("./pages/admin/AdminMerchants"));
const AdminMerchantDetail = lazy(() =>
  import("./pages/admin/AdminMerchantDetail"),
);
const Home = lazy(() => import("./pages/Home"));
const MerchantRegistration = lazy(() =>
  import("./pages/merchantAuth/merchantRegister").then((m) => ({
    default: m.MerchantRegistration,
  })),
);
const MerchantLogin = lazy(() =>
  import("./pages/merchantAuth/merchantLogin").then((m) => ({
    default: m.MerchantLogin,
  })),
);
const ForgotPassword = lazy(() =>
  import("./pages/merchantAuth/forgotPassword").then((m) => ({
    default: m.ForgotPassword,
  })),
);
const Login = lazy(() => import("./pages/customer/Login"));
const Register = lazy(() => import("./pages/customer/Register"));
const Join = lazy(() => import("./pages/customer/Join"));
const ProgramJoin = lazy(() => import("./pages/customer/ProgramJoin"));
const Wallet = lazy(() => import("./pages/customer/Wallet"));
const CardDetail = lazy(() => import("./pages/customer/CardDetail"));
const Businesses = lazy(() => import("./pages/customer/Businesses"));
const BusinessDetail = lazy(() => import("./pages/customer/BusinessDetail"));
const ProgramDetail = lazy(() => import("./pages/customer/ProgramDetail"));
const Vouchers = lazy(() => import("./pages/customer/Vouchers"));
const VoucherDetail = lazy(() => import("./pages/customer/VoucherDetail"));
const Profile = lazy(() => import("./pages/customer/Profile"));
const SignInChoice = lazy(() => import("./pages/SignInChoice"));
const SignUpChoice = lazy(() => import("./pages/SignUpChoice"));
const UIPreview = lazy(() => import("./pages/UIPreview"));
const CustomerLayout = lazy(() => import("./layouts/CustomerLayout"));
const MerchantDashboard = lazy(() =>
  import("./pages/merchant/MerchantDashboard"),
);
const LoyaltyPrograms = lazy(() => import("./pages/merchant/LoyaltyPrograms"));
const CreateLoyaltyProgram = lazy(() =>
  import("./pages/merchant/CreateLoyaltyProgram"),
);
const LoyaltyProgramDetails = lazy(() =>
  import("./pages/merchant/LoyaltyProgramDetails"),
);
const EditLoyaltyProgram = lazy(() =>
  import("./pages/merchant/EditLoyaltyProgram"),
);
const Products = lazy(() => import("./pages/merchant/Products"));
const Customers = lazy(() => import("./pages/merchant/Customers"));
const CustomerDetails = lazy(() => import("./pages/merchant/CustomerDetails"));
const MerchantVouchers = lazy(() => import("./pages/merchant/Vouchers"));
const MerchantQrCode = lazy(() =>
  import("./components/merchant/MerchantQrCode"),
);
const Settings = lazy(() => import("./pages/merchant/Settings"));

const RouteFallback = () => (
  <div className="flex min-h-screen items-center justify-center bg-white">
    <p className="text-sm text-[#23140C]/70">Loading...</p>
  </div>
);

const MerchantProtectedRoute = ({ children }) => {
  const { user, merchant, loading } = useAuth();

  if (loading) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-white">
        <p className="text-[#23140C]">Loading your merchant workspace...</p>
      </div>
    );
  }

  if (!user || user.role !== "merchant" || !merchant) {
    return <Navigate to="/merchant/login" replace />;
  }

  return children;
};

// Merchant routes subtree wrapper providing merchant auth state only where needed
const MerchantRoot = () => (
  <AuthProvider>
    <Outlet />
  </AuthProvider>
);

// Customer routes subtree wrapper providing customer auth state
const CustomerRoot = () => (
  <CustomerAuthProvider>
    <Outlet />
  </CustomerAuthProvider>
);

// Admin routes subtree wrapper providing admin auth state
const AdminRoot = () => (
  <AdminAuthProvider>
    <Outlet />
  </AdminAuthProvider>
);

const router = createBrowserRouter([
  // Landing Page
  { path: "/", element: <Home /> },

  // Auth Choice Pages
  { path: "/sign-in", element: <SignInChoice /> },
  { path: "/sign-up", element: <SignUpChoice /> },

  // UI Component Preview
  { path: "/ui-preview", element: <UIPreview /> },

  // Customer Routes (wrapped in CustomerAuthProvider)
  {
    element: <CustomerRoot />,
    children: [
      { path: "/login", element: <Login /> },
      { path: "/register", element: <Register /> },
      { path: "/join/:merchantSlug", element: <Join /> },
      { path: "/businesses/:slug/programs/:id/join", element: <ProgramJoin /> },

      // Protected Customer Pages
      {
        element: (
          <CustomerProtectedRoute>
            <CustomerLayout />
          </CustomerProtectedRoute>
        ),
        children: [
          { path: "/wallet", element: <Wallet /> },
          { path: "/wallet/:cardId", element: <CardDetail /> },
          { path: "/businesses", element: <Businesses /> },
          { path: "/businesses/:slug", element: <BusinessDetail /> },
          {
            path: "/businesses/:slug/programs/:id",
            element: <ProgramDetail />,
          },
          { path: "/vouchers", element: <Vouchers /> },
          { path: "/vouchers/:id", element: <VoucherDetail /> },
          { path: "/profile", element: <Profile /> },
        ],
      },
    ],
  },

  // Merchant Routes (wrapped in AuthProvider via MerchantRoot)
  {
    element: <MerchantRoot />,
    children: [
      { path: "/merchant/register", element: <MerchantRegistration /> },
      { path: "/merchant/login", element: <MerchantLogin /> },
      { path: "/merchant/forgot-password", element: <ForgotPassword /> },

      {
        element: (
          <MerchantProtectedRoute>
            <Outlet />
          </MerchantProtectedRoute>
        ),
        children: [
          { path: "/merchant/dashboard", element: <MerchantDashboard /> },
          { path: "/merchant/loyalty-programs", element: <LoyaltyPrograms /> },
          {
            path: "/merchant/loyalty-programs/create",
            element: <CreateLoyaltyProgram />,
          },
          {
            path: "/merchant/loyalty-programs/:id/edit",
            element: <EditLoyaltyProgram />,
          },
          {
            path: "/merchant/loyalty-programs/:id",
            element: <LoyaltyProgramDetails />,
          },
          { path: "/merchant/products", element: <Products /> },
          { path: "/merchant/customers", element: <Customers /> },
          { path: "/merchant/customers/:id", element: <CustomerDetails /> },
          { path: "/merchant/vouchers", element: <MerchantVouchers /> },
          { path: "/merchant/settings", element: <Settings /> },
          {
            path: "/merchant/reward-programs/:id/edit",
            element: <EditLoyaltyProgram />,
          },
          {
            path: "/merchant/reward-programs/:id",
            element: <LoyaltyProgramDetails />,
          },
          { path: "/merchant/qr-code", element: <MerchantQrCode /> },
        ],
      },

      // Legacy Redirects
      {
        path: "/merchant/reward-programs",
        element: <Navigate to="/merchant/loyalty-programs" replace />,
      },
      {
        path: "/merchant/reward-programs/create",
        element: <Navigate to="/merchant/loyalty-programs/create" replace />,
      },
      {
        path: "/merchant/rewards",
        element: <Navigate to="/merchant/loyalty-programs" replace />,
      },
    ],
  },

  // Admin Routes (wrapped in AdminAuthProvider)
  {
    element: <AdminRoot />,
    errorElement: <AdminErrorPage />,
    children: [
      { path: "/admin/login", element: <AdminLogin /> },
      {
        path: "/admin",
        element: (
          <AdminProtectedRoute>
            <AdminLayout />
          </AdminProtectedRoute>
        ),
        children: [
          { index: true, element: <AdminDashboard /> },
          { path: "merchants", element: <AdminMerchants /> },
          { path: "merchants/:id", element: <AdminMerchantDetail /> },
        ],
      },
    ],
  },

  // Fallback (placed after explicit routes)
  { path: "*", element: <Navigate to="/" replace /> },
]);

export const App = () => {
  return (
    <>
      <Suspense fallback={<RouteFallback />}>
        <RouterProvider router={router} />
      </Suspense>
      <Toaster position="top-right" />
    </>
  );
};

export default App;
