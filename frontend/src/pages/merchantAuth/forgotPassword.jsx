import { useForm } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { Link } from "react-router-dom";
import toast from "react-hot-toast";
import { useAuth } from "../../auth/AuthContext";
import { Logo } from "../../components/ui/Logo";
import { ForgotPasswordSchema } from "../../schema/forgotPasswordSchema";

export const ForgotPassword = () => {
  const { forgotPassword } = useAuth();

  const handleForgotPassword = async (data) => {
    try {
      const response = await forgotPassword(data.email);

      toast.success(response.message || "Password reset link sent!");
    } catch (error) {
      console.error("Forgot password failed:", error);

      if (error.response) {
        toast.error(
          error.response.data.message || "Unable to send reset link.",
        );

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
  } = useForm();
  return (
    <div className="min-h-screen flex items-center justify-center bg-[#f8f5ef] px-4 py-10">
      <div className="w-full max-w-md text-center">
        <div className="mb-6 flex justify-center">
          <Logo size="lg" to="/" />
        </div>

        <div className="w-full rounded-2xl bg-white p-8 shadow-lg text-left">
          <div className="mb-8 text-center">
            <h1 className="text-3xl font-bold text-[#23140c]">
              Forgot Password?
            </h1>

            <p className="mt-2 text-gray-500">
              Enter your email address and we'll send you a link to reset your
              password.
            </p>
          </div>

          <form
            onSubmit={handleSubmit(handleForgotPassword)}
            className="space-y-5"
          >
            <div>
              <label className="mb-2 block font-medium text-[#23140c]">
                Email Address
              </label>

              <input
                type="email"
                placeholder="Enter your email"
                {...register("email")}
                className="w-full rounded-lg border border-gray-300 px-4 py-3 outline-none focus:border-[#91040c]"
              />

              {errors.email && (
                <p className="mt-1 text-sm text-red-600">
                  {errors.email.message}
                </p>
              )}
            </div>

            <button
              type="submit"
              disabled={isSubmitting}
              className="w-full rounded-lg bg-[#91040c] py-3 font-semibold text-white transition hover:bg-[#72030a] disabled:cursor-not-allowed disabled:opacity-60"
            >
              {isSubmitting ? "Sending..." : "Send Reset Link"}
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
