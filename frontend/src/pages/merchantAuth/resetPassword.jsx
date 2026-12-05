import { useForm } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { Link, useNavigate, useSearchParams } from "react-router-dom";
import toast from "react-hot-toast";
import { useAuth } from "../../auth/AuthContext";
import { Logo } from "../../components/ui/Logo";
import { ResetPasswordSchema } from "../../schema/resetPasswordSchema";

export const ResetPassword = () => {
  const [searchParams] = useSearchParams();
  const navigate = useNavigate();

  const token = searchParams.get("token");
  const email = searchParams.get("email");
  const { resetPassword } = useAuth();

  const handleResetPassword = async (data) => {
    try {
      const response = await resetPassword({
        token,
        email,
        password: data.password,
        password_confirmation: data.password_confirmation,
      });

      toast.success(response.message || "Password reset successfully!");

      navigate("/merchant/login", { replace: true });
    } catch (error) {
      console.error("Password reset failed:", error);

      if (error.response) {
        toast.error(error.response.data.message || "Unable to reset password.");

        if (error.response.data.errors) {
          Object.values(error.response.data.errors)
            .flat()
            .forEach((message) => toast.error(message));
        }
      } else {
        toast.error("Unable to connect to the server. Please try again.");
      }
    }
  };

  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm({
    resolver: zodResolver(ResetPasswordSchema),
  });
  return (
    <div className="min-h-screen flex items-center justify-center bg-[#f8f5ef] px-4 py-10">
      <div className="w-full max-w-md text-center">
        <div className="mb-6 flex justify-center">
          <Logo size="lg" to="/" />
        </div>

        <div className="w-full rounded-2xl bg-white p-8 shadow-lg text-left">
          <div className="mb-8 text-center">
            <h1 className="text-3xl font-bold text-[#23140c]">
              Reset Password
            </h1>

            <p className="mt-2 text-gray-500">
              Create a new password for your merchant account.
            </p>
          </div>

          <form
            onSubmit={handleSubmit(handleResetPassword)}
            className="space-y-5"
          >
            {/* New Password */}
            <div>
              <label className="mb-2 block font-medium text-[#23140c]">
                New Password
              </label>

              <input
                type="password"
                placeholder="Enter new password"
                {...register("password")}
                className="w-full rounded-lg border border-gray-300 px-4 py-3 outline-none focus:border-[#91040c]"
              />

              {errors.password && (
                <p className="mt-1 text-sm text-red-600">
                  {errors.password.message}
                </p>
              )}
            </div>

            {/* Confirm Password */}
            <div>
              <label className="mb-2 block font-medium text-[#23140c]">
                Confirm Password
              </label>

              <input
                type="password"
                placeholder="Confirm new password"
                {...register("password_confirmation")}
                className="w-full rounded-lg border border-gray-300 px-4 py-3 outline-none focus:border-[#91040c]"
              />

              {errors.password_confirmation && (
                <p className="mt-1 text-sm text-red-600">
                  {errors.password_confirmation.message}
                </p>
              )}
            </div>

            <button
              type="submit"
              disabled={isSubmitting}
              className="w-full rounded-lg bg-[#91040c] py-3 font-semibold text-white transition hover:bg-[#72030a] disabled:cursor-not-allowed disabled:opacity-60"
            >
              {isSubmitting ? "Resetting..." : "Reset Password"}
            </button>
          </form>

          <p className="mt-6 text-center text-sm text-gray-600">
            Remember your password?{" "}
            <Link
              to="/merchant/login"
              className="font-semibold text-[#91040c] hover:underline"
            >
              Back to Login
            </Link>
          </p>
        </div>
      </div>
    </div>
  );
};
